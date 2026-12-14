<?php

namespace App\Support;

class WebsitePermissions
{
    public const ALL = [
        'view_website',
        'read_catalog',
        'create_product',
        'update_product',
        'delete_product',
        'view_internal_price',
        'update_price',
        'upload_product_image',
        'read_json',
        'read_article',
        'create_article',
        'update_article',
        'delete_article',
        'import_markdown',
        'upload_article_image',
        'publish_catalog',
        'publish_article',
        'read_service',
        'create_service',
        'update_service',
        'publish_service',
        'view_own_activity',
    ];

    public const LABELS = [
        'view_website' => 'Lihat website',
        'read_catalog' => 'Baca katalog',
        'create_product' => 'Tambah produk',
        'update_product' => 'Edit produk',
        'delete_product' => 'Hapus produk',
        'view_internal_price' => 'Lihat harga internal',
        'update_price' => 'Ubah harga',
        'upload_product_image' => 'Unggah gambar produk',
        'read_json' => 'Baca JSON',
        'read_article' => 'Baca artikel',
        'create_article' => 'Buat artikel',
        'update_article' => 'Edit artikel',
        'delete_article' => 'Hapus artikel',
        'import_markdown' => 'Impor Markdown',
        'upload_article_image' => 'Unggah gambar artikel',
        'publish_catalog' => 'Publikasikan katalog',
        'publish_article' => 'Publikasikan artikel',
        'read_service' => 'Lihat layanan',
        'create_service' => 'Tambah layanan',
        'update_service' => 'Edit layanan',
        'publish_service' => 'Publikasikan layanan',
        'view_own_activity' => 'Lihat aktivitas sendiri',
    ];
}
