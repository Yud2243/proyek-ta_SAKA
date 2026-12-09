<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;

class ArticleMetadata
{
    public const TEXT_FIELDS = [
        'topic' => 'Topik', 'intent' => 'Intent pencarian', 'funnel' => 'Tahap funnel',
        'reviewer' => 'Peninjau', 'cover_alt_text' => 'Teks alternatif sampul',
    ];

    public const PUBLIC_FIELDS = ['tags', 'cover_alt_text', 'internal_links', 'faq', 'json_ld'];

    public static function rules(): array
    {
        $root = 'editorial_metadata';
        $groups = ['keywords', 'tags', 'internal_links', 'faq', 'json_ld'];
        $rules = [
            $root => ['nullable', 'array:'.implode(',', array_merge(array_keys(self::TEXT_FIELDS), $groups))],
            "$root.keywords" => ['nullable', 'array', 'max:30'],
            "$root.keywords.*" => ['required', 'string', 'distinct', 'max:120'],
            "$root.tags" => ['nullable', 'array', 'max:30'],
            "$root.tags.*" => ['required', 'string', 'distinct', 'max:80'],
            "$root.internal_links" => ['nullable', 'array', 'max:30'],
            "$root.internal_links.*" => ['required', 'array:label,url'],
            "$root.internal_links.*.label" => ['required', 'string', 'max:180'],
            "$root.internal_links.*.url" => ['required', 'string', 'max:500', 'regex:~^/(?!/)[a-z0-9._/%?&=#-]*$~iD'],
            "$root.faq" => ['nullable', 'array', 'max:20'],
            "$root.faq.*" => ['required', 'array:question,answer'],
            "$root.faq.*.question" => ['required', 'string', 'max:400'],
            "$root.faq.*.answer" => ['required', 'string', 'max:2500'],
            "$root.json_ld" => ['nullable', 'array', self::structuredDataRule()],
        ];
        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $rules["$root.$field"] = ['nullable', 'string', 'max:255'];
        }

        return $rules;
    }

    public static function prepareForm(Request $request): void
    {
        $data = $request->input('editorial_metadata');
        if (! is_array($data)) {
            return;
        }
        foreach (['keywords', 'tags'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $values = array_map('trim', preg_split('/[\r\n,]+/', $data[$key]));
                $data[$key] = array_values(array_unique(array_filter($values, fn ($value) => $value !== '')));
            }
        }
        foreach (['internal_links', 'faq', 'json_ld'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $decoded = json_decode($data[$key], true);
                if (is_array($decoded)) {
                    $data[$key] = $decoded;
                }
            }
        }
        $request->merge(['editorial_metadata' => $data]);
    }

    private static function structuredDataRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                return;
            }
            if (strlen((string) json_encode($value)) > 30000) {
                $fail('Ukuran JSON-LD maksimum 30 KB.');
                return;
            }

            $nodes = array_is_list($value) ? $value : [$value];
            $seen = [];
            if ($nodes === []) {
                $fail('Isi JSON-LD dengan objek Schema.org.');
            }
            foreach ($nodes as $node) {
                if (! is_array($node) || ! in_array($node['@context'] ?? null, ['https://schema.org', 'https://schema.org/', 'http://schema.org', 'http://schema.org/'], true)) {
                    $fail('Setiap dokumen JSON-LD harus menggunakan konteks Schema.org.');
                    return;
                }
                $entities = $node['@graph'] ?? [$node];
                if (! is_array($entities) || ! array_is_list($entities) || $entities === []) {
                    $fail('Graf JSON-LD harus berisi daftar objek.');
                    return;
                }
                foreach ($entities as $entity) {
                    $types = is_array($entity) ? ($entity['@type'] ?? []) : [];
                    $types = is_string($types) ? [$types] : $types;
                    if (! is_array($types) || $types === [] || count(array_filter($types, 'is_string')) !== count($types)) {
                        $fail('Setiap entitas JSON-LD membutuhkan @type.');
                        return;
                    }
                    $id = $entity['@id'] ?? null;
                    if ($id !== null && (! is_string($id) || $id === '')) {
                        $fail('@id JSON-LD harus berupa teks.');
                        return;
                    }
                    sort($types);
                    $identity = $id !== null ? 'id:'.$id : 'type:'.implode('|', $types);
                    if (isset($seen[$identity])) {
                        $fail('Skema JSON-LD duplikat. Gunakan @id unik untuk entitas dengan tipe yang sama.');
                        return;
                    }
                    $seen[$identity] = true;
                }
            }
        };
    }
}
