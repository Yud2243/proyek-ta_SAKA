import fs from 'node:fs/promises';
import path from 'node:path';
import type { APIRoute } from 'astro';
import { z } from 'zod';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { mutateStore } from '@/lib/storage';

const UpdateMediaSchema = z.object({
  altText: z.string().max(250),
});

export const PATCH: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'media:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const body = await context.request.json().catch(() => null);
  const parsed = UpdateMediaSchema.safeParse(body);
  if (!parsed.success) {
    return jsonResponse({ ok: false, error: 'Alt text tidak valid.' }, 400);
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.media.findIndex((m) => m.id === id);
      if (idx === -1) throw new Error('Media tidak ditemukan.');
      draft.media[idx].altText = parsed.data.altText;
      return draft.media[idx];
    });
    return jsonResponse({ ok: true, media: result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal memperbarui media.' },
      404
    );
  }
};

export const DELETE: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'media:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.media.findIndex((m) => m.id === id);
      if (idx === -1) throw new Error('Media tidak ditemukan.');
      const asset = draft.media[idx];

      // Pastikan gambar yang digunakan produk lain tidak terhapus secara tidak sengaja
      const usedBy = draft.products.filter(
        (p) => p.fotoUtama === asset.url || p.galeriFoto.some((g) => g.url === asset.url)
      );
      if (usedBy.length > 0) {
        const names = usedBy.slice(0, 3).map((p) => p.nama).join(', ');
        throw new Error(
          `Gambar masih digunakan oleh ${usedBy.length} produk (${names}). Lepaskan referensi dari produk terlebih dahulu.`
        );
      }

      draft.media.splice(idx, 1);
      return asset;
    });

    if (result.url.startsWith('/uploads/')) {
      const filePath = path.resolve('./public', result.url.replace(/^\/+/, ''));
      await fs.unlink(filePath).catch(() => {});
    }

    return jsonResponse({ ok: true, message: 'Media berhasil dihapus.' });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal menghapus media.' },
      400
    );
  }
};
