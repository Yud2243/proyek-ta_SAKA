import type { APIRoute } from 'astro';
import { z } from 'zod';
import { hashPassword } from '@/lib/auth/crypto';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { PermissionEnum, PublicUserSchema, RoleEnum } from '@/lib/schemas';
import { mutateStore } from '@/lib/storage';
import { nowIso } from '@/lib/utils/format';

const UpdateUserSchema = z.object({
  nama: z.string().min(2).max(100).optional(),
  email: z.string().email().optional(),
  password: z.string().min(8).optional(),
  role: RoleEnum.optional(),
  allowedWebsiteIds: z.array(z.string()).optional(),
  websitePermissions: z.record(z.string(), z.array(PermissionEnum)).optional(),
  aktif: z.boolean().optional(),
});

export const PUT: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'users:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  const body = await context.request.json().catch(() => null);
  const parsed = UpdateUserSchema.safeParse(body);
  if (!parsed.success) {
    return jsonResponse({ ok: false, error: 'Data pengguna tidak valid.' }, 400);
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.users.findIndex((u) => u.id === id);
      if (idx === -1) throw new Error('Pengguna tidak ditemukan.');

      const current = draft.users[idx];
      const next = {
        ...current,
        nama: parsed.data.nama ?? current.nama,
        email: parsed.data.email ?? current.email,
        role: parsed.data.role ?? current.role,
        allowedWebsiteIds: parsed.data.allowedWebsiteIds ?? current.allowedWebsiteIds,
        websitePermissions: parsed.data.websitePermissions ?? current.websitePermissions,
        aktif: parsed.data.aktif ?? current.aktif,
        passwordHash: parsed.data.password
          ? hashPassword(parsed.data.password)
          : current.passwordHash,
        updatedAt: nowIso(),
      };
      draft.users[idx] = next;
      return PublicUserSchema.parse(next);
    });

    return jsonResponse({ ok: true, user: result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal memperbarui pengguna.' },
      404
    );
  }
};

export const DELETE: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'users:manage' });
  if ('error' in auth) return auth.error;

  const id = context.params.id ?? '';
  if (id === auth.session.userId) {
    return jsonResponse({ ok: false, error: 'Tidak dapat menghapus akun yang sedang login.' }, 400);
  }

  try {
    await mutateStore((draft) => {
      const idx = draft.users.findIndex((u) => u.id === id);
      if (idx === -1) throw new Error('Pengguna tidak ditemukan.');
      draft.users.splice(idx, 1);
    });
    return jsonResponse({ ok: true, message: 'Pengguna berhasil dihapus.' });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal menghapus pengguna.' },
      404
    );
  }
};
