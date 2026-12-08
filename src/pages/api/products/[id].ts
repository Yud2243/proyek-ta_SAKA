import type { APIRoute } from 'astro';
import { z } from 'zod';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { canAccessWebsite, hasPermission, hasWebsitePermission } from '@/lib/auth/rbac';
import { createDraftRecord } from '@/lib/publish/engine';
import {
  PriceVisibilityEnum,
  ProductImageSchema,
  ProductSchema,
  ProductSpecSchema,
  ProductStatusEnum,
  ProductVariationSchema,
} from '@/lib/schemas';
import { mutateStore, readStore } from '@/lib/storage';
import { findDuplicateSkuOrSlug, nowIso, slugify } from '@/lib/utils/format';

const UpdateProductSchema = z.object({
  sku: z.string().min(1).max(80).optional(),
  nama: z.string().min(2).max(200).optional(),
  slug: z.string().min(2).max(220).optional(),
  kategoriId: z.string().optional(),
  kategoriNama: z.string().optional(),
  harga: z.number().min(0).optional(),
  hargaPromo: z.number().min(0).nullable().optional(),
  hargaModalInternal: z.number().min(0).nullable().optional(),
  catatanInternal: z.string().optional(),
  deskripsiSingkat: z.string().optional(),
  deskripsiLengkap: z.string().optional(),
  spesifikasi: z.array(ProductSpecSchema).optional(),
  material: z.string().optional(),
  warna: z.array(z.string()).optional(),
  ukuran: z.string().optional(),
  variasi: z.array(ProductVariationSchema).optional(),
  minimumOrder: z.number().int().min(1).optional(),
  fotoUtama: z.string().optional(),
  galeriFoto: z.array(ProductImageSchema).optional(),
  status: ProductStatusEnum.optional(),
  visibilitasHarga: PriceVisibilityEnum.optional(),
  metaTitle: z.string().optional(),
  metaDescription: z.string().optional(),
});

export const GET: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'product:read', requireCsrf: false });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const store = await readStore();
  const product = store.products.find((p) => p.id === id);
  if (!product) {
    return jsonResponse({ ok: false, error: 'Produk tidak ditemukan.' }, 404);
  }
  if (!canAccessWebsite(auth.session, product.websiteId)) {
    return jsonResponse({ ok: false, error: 'Akses ditolak.' }, 403);
  }

  const safeProduct = hasWebsitePermission(auth.session, product.websiteId, 'price:internal:view')
    ? product : { ...product, hargaModalInternal: null, catatanInternal: '' };
  return jsonResponse({ ok: true, product: safeProduct });
};

export const PUT: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'product:update' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const body = await context.request.json().catch(() => null);
  const parsed = UpdateProductSchema.safeParse(body);
  if (!parsed.success) {
    return jsonResponse(
      { ok: false, error: parsed.error.issues[0]?.message ?? 'Data tidak valid.' },
      400
    );
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.products.findIndex((p) => p.id === id);
      if (idx === -1) throw new Error('Produk tidak ditemukan.');
      const before = draft.products[idx];

      if (!canAccessWebsite(auth.session, before.websiteId)) {
        throw new Error('Anda tidak memiliki izin mengakses website produk ini.');
      }
      if (!hasWebsitePermission(auth.session, before.websiteId, 'product:update')) {
        throw new Error('Izin memperbarui produk tidak tersedia.');
      }
      const changesPrice = parsed.data.harga !== undefined || parsed.data.hargaPromo !== undefined || parsed.data.hargaModalInternal !== undefined;
      if (changesPrice && !hasWebsitePermission(auth.session, before.websiteId, 'price:update')) {
        throw new Error('Izin memperbarui harga tidak tersedia.');
      }
      if (parsed.data.hargaModalInternal !== undefined && !hasWebsitePermission(auth.session, before.websiteId, 'price:internal:view')) {
        throw new Error('Izin harga internal tidak tersedia.');
      }

      const nextSku = parsed.data.sku ?? before.sku;
      const nextSlug = parsed.data.slug ? slugify(parsed.data.slug) : before.slug;
      const dup = findDuplicateSkuOrSlug(draft.products, before.websiteId, nextSku, nextSlug, id);
      if (dup.duplicateSku) throw new Error(`SKU "${nextSku}" sudah digunakan pada website ini.`);
      if (dup.duplicateSlug) throw new Error(`Slug "${nextSlug}" sudah digunakan pada website ini.`);

      const category = parsed.data.kategoriId
        ? draft.categories.find((c) => c.id === parsed.data.kategoriId)
        : undefined;

      const updated = ProductSchema.parse({
        ...before,
        ...parsed.data,
        sku: nextSku,
        slug: nextSlug,
        kategoriNama: category ? category.nama : parsed.data.kategoriNama ?? before.kategoriNama,
        updatedAt: nowIso(),
        updatedBy: auth.session.username,
      });

      draft.products[idx] = updated;

      const website = draft.websites.find((w) => w.id === updated.websiteId);
      draft.drafts.unshift(
        createDraftRecord({
          websiteId: updated.websiteId,
          productId: updated.id,
          productName: updated.nama,
          action: 'update',
          summary: `Perbarui produk "${updated.nama}"`,
          beforeData: before as unknown as Record<string, unknown>,
          afterData: updated as unknown as Record<string, unknown>,
          baseSha: website?.lastCommitSha ?? null,
          createdBy: auth.session.username,
        })
      );

      return updated;
    });

    return jsonResponse({ ok: true, product: result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal memperbarui produk.' },
      400
    );
  }
};

export const DELETE: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'product:archive' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const url = new URL(context.request.url);
  const permanent = url.searchParams.get('permanent') === 'true';

  if (permanent && !hasPermission(auth.session.role, 'product:delete')) {
    return jsonResponse(
      { ok: false, error: 'Hanya Super Admin yang dapat menghapus produk secara permanen.' },
      403
    );
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.products.findIndex((p) => p.id === id);
      if (idx === -1) throw new Error('Produk tidak ditemukan.');
      const target = draft.products[idx];

      if (!canAccessWebsite(auth.session, target.websiteId)) {
        throw new Error('Anda tidak memiliki izin mengakses website produk ini.');
      }
      if (!hasWebsitePermission(auth.session, target.websiteId, 'product:delete')) {
        throw new Error('Izin menghapus/mengarsipkan produk tidak tersedia.');
      }

      const website = draft.websites.find((w) => w.id === target.websiteId);

      if (permanent) {
        draft.products.splice(idx, 1);
        draft.drafts.unshift(
          createDraftRecord({
            websiteId: target.websiteId,
            productId: target.id,
            productName: target.nama,
            action: 'delete',
            summary: `Hapus permanen produk "${target.nama}"`,
            beforeData: target as unknown as Record<string, unknown>,
            afterData: null,
            baseSha: website?.lastCommitSha ?? null,
            createdBy: auth.session.username,
          })
        );
        return { mode: 'permanent' };
      }

      const archived = {
        ...target,
        status: 'arsip' as const,
        updatedAt: nowIso(),
        updatedBy: auth.session.username,
      };
      draft.products[idx] = archived;
      draft.drafts.unshift(
        createDraftRecord({
          websiteId: target.websiteId,
          productId: target.id,
          productName: target.nama,
          action: 'archive',
          summary: `Arsipkan produk "${target.nama}"`,
          beforeData: target as unknown as Record<string, unknown>,
          afterData: archived as unknown as Record<string, unknown>,
          baseSha: website?.lastCommitSha ?? null,
          createdBy: auth.session.username,
        })
      );
      return { mode: 'archive', product: archived };
    });

    return jsonResponse({ ok: true, ...result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal menghapus/mengarsipkan produk.' },
      400
    );
  }
};
