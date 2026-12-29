<?php

namespace App\Support;

use DomainException;

class ImportedProductPage
{
    public function update(string $html, string $domain, array $changes): string
    {
        if (! preg_match('~<main\b[^>]*>.*?</main\s*>~is', $html, $main, PREG_OFFSET_CAPTURE)) {
            throw new DomainException('Bagian utama halaman produk tidak ditemukan di GitHub.');
        }

        [$before, $offset] = $main[0];
        $heading = '~(<h1\b[^>]*>).*?(</h1\s*>)~is';
        if (! preg_match($heading, $before)) {
            throw new DomainException('Judul halaman produk tidak ditemukan di GitHub.');
        }

        $after = $before;
        if (isset($changes['name'])) {
            $after = preg_replace_callback($heading, fn (array $match) => $match[1].$this->escape($changes['name']).$match[2], $after, 1);
        }
        if (array_key_exists('description', $changes)) {
            $after = $this->updateSummary($after, 'description', nl2br($this->escape($changes['description']), false));
        }
        if (isset($changes['public_price'])) {
            $minimum = $changes['public_price'];
            $maximum = $changes['public_price_max'] ?? $minimum;
            $price = $this->formatPrice($minimum);
            if ($maximum > $minimum) {
                $price .= ' – '.$this->formatPrice($maximum);
            }
            $after = $this->updatePrice($after, $domain, $price);
        }
        if (isset($changes['image'])) {
            $after = preg_replace_callback('~<img\b[^>]*>~i', function (array $match) use ($changes) {
                $img = preg_replace('~\s(?:srcset|sizes)\s*=\s*(["\']).*?\1~is', '', $match[0]);

                return $this->setAttribute($img, 'src', $changes['image']);
            }, $after, 1, $covers);
            if ($covers === 0) {
                $after = $this->updateSummary($after, 'image', '<img src="'.$this->escape($changes['image']).'" alt="" decoding="async" style="max-width:100%;height:auto">');
            }
        }

        $html = substr_replace($html, $after, $offset, strlen($before));
        $imageUrl = isset($changes['image']) ? 'https://'.$domain.$changes['image'] : null;
        $metadata = [
            'description' => $changes['description'] ?? null,
            'og:description' => $changes['description'] ?? null,
            'twitter:description' => $changes['description'] ?? null,
            'og:title' => $changes['name'] ?? null,
            'twitter:title' => $changes['name'] ?? null,
            'og:image' => $imageUrl,
            'og:image:secure_url' => $imageUrl,
            'twitter:image' => $imageUrl,
        ];
        $html = preg_replace_callback('~<meta\b[^>]*>~i', function (array $match) use ($metadata) {
            if (! preg_match('~\s(?:name|property)\s*=\s*(["\'])(.*?)\1~is', $match[0], $attribute)) {
                return $match[0];
            }
            $value = $metadata[strtolower($attribute[2])] ?? null;

            return $value === null ? $match[0] : $this->setAttribute($match[0], 'content', $value);
        }, $html);

        return preg_replace_callback('~(<script\b[^>]*\btype\s*=\s*["\']application/ld\+json["\'][^>]*>)(.*?)(</script\s*>)~is',
            function (array $match) use ($changes, $imageUrl) {
                $data = json_decode($match[2], true);
                if (! is_array($data) || ! $this->updateProductSchema($data, $changes, $imageUrl)) {
                    return $match[0];
                }

                return $match[1]."\n".json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR)."\n".$match[3];
            }, $html);
    }

    private function updateProductSchema(array &$data, array $changes, ?string $imageUrl): bool
    {
        if (in_array('Product', (array) ($data['@type'] ?? []), true)) {
            $old = $data;
            foreach (['name', 'description'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $data[$field] = $changes[$field];
                }
            }
            if ($imageUrl !== null) {
                $images = (array) ($data['image'] ?? []);
                $data['image'] = [$imageUrl, ...array_slice($images, 1)];
            }
            if (isset($changes['public_price'])) {
                $min = $changes['public_price'];
                $max = $changes['public_price_max'] ?? $min;
                $price = $max > $min
                    ? ['@type' => 'AggregateOffer', 'lowPrice' => $min, 'highPrice' => $max, 'priceCurrency' => 'IDR']
                    : ['@type' => 'Offer', 'price' => $min, 'priceCurrency' => 'IDR'];
                $previous = $data['offers'] ?? [];
                $properties = array_intersect_key((array) $previous, array_flip(['@id', 'url', 'availability', 'itemCondition', 'seller']));
                $data['offers'] = $price + $properties;
            }

            return $data !== $old;
        }

        $changed = false;
        $entries = array_is_list($data) ? $data : ($data['@graph'] ?? []);
        if (! is_array($entries)) {
            return false;
        }
        foreach ($entries as &$child) {
            if (is_array($child)) {
                $changed = $this->updateProductSchema($child, $changes, $imageUrl) || $changed;
            }
        }

        if ($changed) {
            if (array_is_list($data)) {
                $data = $entries;
            } else {
                $data['@graph'] = $entries;
            }
        }

        return $changed;
    }

    private function updatePrice(string $main, string $domain, string $price): string
    {
        $class = match ($domain) {
            'hamperslebaran.biz.id' => 'hl-product-price',
            'parcellebaran.web.id' => 'product-current-price',
            'souvenirwisuda.web.id' => 'price',
            'souvenirlebaran.web.id' => 'lb-card-price',
            default => null,
        };

        if ($class !== null) {
            $pattern = '~(<(p|div|span)\b[^>]*\sclass=(["\'])(?:[^"\']*\s)?'.$class.'(?:\s[^"\']*)?\3[^>]*>)(.*?)(</\2\s*>)~is';
            $main = preg_replace_callback($pattern, function (array $match) use ($price) {
                $amount = 'Rp(?:\s|&nbsp;)*[0-9][0-9.,]*';
                $value = preg_replace_callback('~'.$amount.'(?:\s*[-–—]\s*(?:Rp\s*)?[0-9][0-9.,]*)?~iu', fn () => $price, $match[4], 1, $replaced);
                if (! $replaced) {
                    throw new DomainException('Format harga asli tidak dikenali di halaman produk.');
                }

                return $match[1].$value.$match[5];
            }, $main, 1, $native);
            if ($native) {
                return preg_replace($this->summaryPattern('price'), '', $main);
            }
        }

        return $this->updateSummary($main, 'price', '<strong>Harga</strong> '.$price);
    }

    private function summaryPattern(string $field): string
    {
        return '~<p\b[^>]*\sdata-saka-product-'.$field.'=""[^>]*>.*?</p\s*>~is';
    }

    private function updateSummary(string $main, string $field, string $content): string
    {
        $marker = 'data-saka-product-'.$field;
        $summary = '<p '.$marker.'="" style="margin:0 0 1rem">'.$content.'</p>';
        $pattern = $this->summaryPattern($field);
        if (preg_match($pattern, $main)) {
            return preg_replace_callback($pattern, fn () => $summary, $main, 1);
        }

        return preg_replace_callback('~</h1\s*>~i', fn (array $match) => $match[0]."\n".$summary, $main, 1);
    }

    private function setAttribute(string $tag, string $name, string $value): string
    {
        $escaped = $this->escape($value);
        $pattern = '~(\s'.$name.'\s*=\s*)(["\']).*?\2~is';
        $updated = preg_replace_callback($pattern, fn (array $match) => $match[1].'"'.$escaped.'"', $tag, 1, $count);

        return $count ? $updated : preg_replace_callback('~\s*(/?>)$~', fn (array $match) => ' '.$name.'="'.$escaped.'"'.$match[1], $tag);
    }

    private function formatPrice(float $price): string
    {
        return 'Rp '.number_format($price, $price === floor($price) ? 0 : 2, ',', '.');
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
