<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use App\Support\SouvenirSiteContent;
use DomainException;
use Illuminate\Console\Command;

class InstallArticleTemplate extends Command
{
    protected $signature = 'saka:install-article-template {domain} {--apply : Kirim adaptor ke GitHub}';

    protected $description = 'Periksa atau pasang renderer template artikel pada repositori website terhubung';

    public function handle(GitHubContentClient $github): int
    {
        try {
            $domain = strtolower($this->argument('domain'));
            $wedding = $domain === SouvenirSiteContent::DOMAIN;
            $profile = $wedding
                ? ['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan']
                : (config('saka-static-sites', [])[$domain] ?? null);
            $site = Website::with('repository')->where('domain', $domain)->where('is_active', true)->first();
            $repo = $site?->repository;
            if (! $repo || ! $profile || strcasecmp($repo->owner, $profile['owner']) !== 0
                || strcasecmp($repo->repository, $profile['repository']) !== 0
                || (isset($profile['branch']) && $profile['branch'] !== $repo->branch)) {
                throw new DomainException('Repositori terhubung untuk website ini belum sesuai.');
            }
            if (! $github->tokenFor($repo)) {
                throw new DomainException('Token GitHub untuk website ini belum tersedia.');
            }

            $builderPath = $wedding ? 'scripts/saka-created-content.cjs' : 'scripts/saka-static-content.cjs';
            $builder = $github->readFile($repo, $builderPath);
            if (! $builder) {
                throw new DomainException('Script publikasi website belum terpasang.');
            }
            $deployment = $github->readFile($repo, 'vercel.json');
            $deployment = $deployment ? json_decode($deployment['content'], true) : null;
            if (! $wedding && (($deployment['buildCommand'] ?? null) !== 'node scripts/saka-static-content.cjs'
                || ($deployment['outputDirectory'] ?? null) !== 'saka-dist')) {
                throw new DomainException('Website belum menggunakan build statis SAKA.');
            }

            $updated = $this->addRenderer($builder['content'], $site, $wedding);
            $links = $github->readFile($repo, 'scripts/saka-article-links.cjs');
            $templatePath = 'scripts/saka-article-template.cjs';
            $current = $github->readFile($repo, $templatePath);
            $module = $this->source('saka-article-template.cjs');
            if ($current && $current['content'] !== $module
                && ! str_contains($current['content'], 'function renderArticleTemplate(')) {
                throw new DomainException('Nama file renderer sudah dipakai untuk script website lain.');
            }
            if (! $this->option('apply')) {
                $this->info("{$domain} siap menerima template artikel.");

                return self::SUCCESS;
            }
            if (! $links) {
                $github->writeFile($repo, 'scripts/saka-article-links.cjs', $this->source('saka-article-links.cjs'), null, 'Install SAKA article link renderer');
            }
            if (($current['content'] ?? null) !== $module) {
                $github->writeFile($repo, $templatePath, $module, $current['sha'] ?? null, 'Install SAKA editorial article template');
            }
            if ($updated !== $builder['content']) {
                $result = $github->writeFile($repo, $builderPath, $updated, $builder['sha'], 'Use editorial template for new SAKA article layouts');
                $this->info("{$domain} menerima commit ".$result['commit_sha'].'.');
            } else {
                $this->info("Adaptor {$domain} aktif di GitHub.");
            }

            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }

    private function source(string $file): string
    {
        $path = base_path('../integrations/saka-static/'.$file);
        if (! is_file($path) || ($contents = file_get_contents($path)) === false) {
            throw new DomainException('File renderer artikel tidak tersedia di proyek SAKA.');
        }

        return $contents;
    }

    private function addRenderer(string $builder, Website $site, bool $wedding): string
    {
        if (str_contains($builder, "require('./saka-article-template.cjs').renderArticleTemplate(")) {
            return $builder;
        }
        if ($wedding) {
            $profile = json_encode(['domain' => $site->domain, 'name' => $site->name], JSON_THROW_ON_ERROR);
            $updated = preg_replace_callback(
                '~^function articlePage\(slug, item(?:,[^\r\n)]*)?\) \{~m',
                fn (array $found) => $found[0]."\n  if (item.template) return require('./saka-article-template.cjs').renderArticleTemplate("
                    .$profile.', '.json_encode('https://'.$site->domain.'/blog/', JSON_THROW_ON_ERROR).' + slug, item);',
                $builder, -1, $count,
            );
        } else {
            $updated = preg_replace_callback(
                '~^(\h*)const page = (`<!doctype html>[^\r\n]+`);~im',
                fn (array $found) => $found[1]."const page = !product && item.template\n"
                    .$found[1]."  ? require('./saka-article-template.cjs').renderArticleTemplate(site, canonical, item)\n"
                    .$found[1].'  : '.$found[2].';',
                $builder, -1, $count,
            );
            if (! str_contains($builder, 'function renderItem(root, site, type, slug, item)')) {
                $count = 0;
            }
        }
        if ($count !== 1 || ! is_string($updated)) {
            throw new DomainException('Bentuk script website berbeda. Adaptor perlu disesuaikan sebelum dipasang.');
        }

        return $updated;
    }
}
