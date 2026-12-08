import type { APIRoute } from 'astro';
import { z } from 'zod';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { mutateStore } from '@/lib/storage';
import { nowIso, slugify } from '@/lib/utils/format';

const UpdateCategorySchema = z.object({
  nama: z.string().min(2).max(100).optional(),
  slug: z.string().min(2).max(120).optional(),
  deskripsi: z.string().optional(),
  urutan: z.number().int().min(0).optional(),
  aktif: z.boolean().optional(),
});

export const PUT: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'category:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const body = await context.request.json().catch(() => null);
  const parsed = UpdateCategorySchema.safeParse(body);
  if (!parsed.success) {
    return jsonResponse({ ok: false, error: 'Data kategori tidak valid.' }, 400);
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.categories.findIndex((c) => c.id === id);
      if (idx === -1) throw new Error('Kategori tidak ditemukan.');
      const next = {
        ...draft.categories[idx],
        ...parsed.data,
        slug: parsed.data.slug ? slugify(parsed.data.slug) : draft.categories[idx].slug,
        updatedAt: nowIso(),
      };
      draft.categories[idx] = next;
      return next;
    });
    return jsonResponse({ ok: true, category: result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal memperbarui kategori.' },
      404
    );
  }
};

export const DELETE: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'category:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  try {
    await mutateStore((draft) => {
      const idx = draft.categories.findIndex((c) => c.id === id);
      if (idx === -1) throw new Error('Kategori tidak ditemukan.');
      draft.categories.splice(idx, 1);
    });
    return jsonResponse({ ok: true, message: 'Kategori berhasil dihapus.' });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal menghapus kategori.' },
      404
    );
  }
};
