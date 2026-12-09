<?php

namespace App\Http\Requests;

use App\Models\WebsiteRepository;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WebsiteRepositoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $mapping = $this->input('catalog_mapping');
        if (is_string($mapping) && ! $this->isJson()) {
            $decoded = json_decode($mapping, true);
            if (is_array($decoded)) {
                $this->merge(['catalog_mapping' => $decoded]);
            }
        }
    }

    public function rules(): array
    {
        $directory = 'regex:/^(?!.*\.\.)[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*$/iD';
        $rootOrDirectory = 'regex:/^(?:\.|(?!.*\.\.)[a-z0-9_-][a-z0-9_.-]*(?:\/[a-z0-9_-][a-z0-9_.-]*)*)$/iD';
        $jsonPath = 'regex:/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/iD';

        return [
            'owner' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9][a-z0-9-]*$/iD'],
            'repository' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_-][a-z0-9_.-]*$/iD'],
            'branch' => ['required', 'string', 'max:191', $directory],
            'product_directory' => ['required', 'string', 'max:255', $rootOrDirectory],
            'article_directory' => ['required', 'string', 'max:255', $rootOrDirectory],
            'image_directory' => ['nullable', 'string', 'max:255', $directory],
            'url_pattern' => ['nullable', 'string', 'max:255', 'regex:~^/(?!/)(?!.*\.\.)(?=.*\{slug\})(?:[a-z0-9_./-]|\{slug\})+$~iD'],
            'adapter' => ['sometimes', Rule::in(array_keys(WebsiteRepository::ADAPTERS))],
            'content_format' => ['nullable', Rule::in(array_keys(WebsiteRepository::CONTENT_FORMATS))],
            'deployment_provider' => ['sometimes', Rule::in(array_keys(WebsiteRepository::DEPLOYMENT_PROVIDERS))],
            'catalog_mapping' => ['nullable', 'array:collection,fields', 'required_array_keys:fields'],
            'catalog_mapping.collection' => ['nullable', 'string', 'max:255', $jsonPath],
            'catalog_mapping.fields' => ['array:'.implode(',', WebsiteRepository::CATALOG_FIELDS), 'required_with:catalog_mapping', 'min:1'],
            'catalog_mapping.fields.*' => ['required', 'string', 'max:255', 'distinct', $jsonPath],
        ];
    }

    public function attributes(): array
    {
        return [
            'owner' => 'pemilik repo',
            'repository' => 'nama repo',
            'branch' => 'cabang GitHub',
            'product_directory' => 'folder produk',
            'article_directory' => 'folder artikel',
            'image_directory' => 'folder gambar',
            'url_pattern' => 'pola URL',
            'content_format' => 'format konten',
            'deployment_provider' => 'penyedia deployment',
            'catalog_mapping' => 'pemetaan JSON',
        ];
    }
}
