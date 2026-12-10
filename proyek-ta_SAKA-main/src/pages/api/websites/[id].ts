import type { APIRoute } from 'astro';
import { z } from 'zod';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { AdapterTypeEnum, DeploymentMethodEnum } from '@/lib/schemas';
import { mutateStore } from '@/lib/storage';
import { generateId, nowIso, nowWib } from '@/lib/utils/format';

const UpdateWebsiteSchema = z.object({
  nama: z.string().min(2).max(120).optional(),
  domain: z.string().min(3).max(200).optional(),
  logoUrl: z.string().optional(),
  githubOwner: z.string().optional(),
  repoName: z.string().optional(),
  branch: z.string().min(1).optional(),
  catalogPath: z.string().min(1).optional(),
  articlePath: z.string().min(1).optional(),
  imageDir: z.string().min(1).optional(),
  articleFormat: z.enum(['markdown', 'mdx', 'html', 'json']).optional(),
  urlPattern: z.string().optional(),
  fieldMapping: z.record(z.string(), z.string()).optional(),
  dataStructure: z.string().optional(),
  deploymentMethod: DeploymentMethodEnum.optional(),
  adapterType: AdapterTypeEnum.optional(),
  protectedBranch: z.boolean().optional(),
  isDemo: z.boolean().optional(),
});

export const PUT: APIRoute = async (context) => {
  const id = context.params.id ?? '';
  const auth = requireAuth(context, { permission: 'website:update', websiteId: id });
  if ('error' in auth) return auth.error;

  const body = await context.request.json().catch(() => null);
  const parsed = UpdateWebsiteSchema.safeParse(body);
  if (!parsed.success) {
    return jsonResponse(
      { ok: false, error: parsed.error.issues[0]?.message ?? 'Data tidak valid.' },
      400
    );
  }

  try {
    const { result } = await mutateStore((draft) => {
      const idx = draft.websites.findIndex((w) => w.id === id);
      if (idx === -1) throw new Error('Website tidak ditemukan.');
      const before = { ...draft.websites[idx] };
      const updated = {
        ...before,
        ...parsed.data,
        updatedAt: nowIso(),
      };
      draft.websites[idx] = updated;
      draft.history.unshift({
        id: generateId('his'),
        userId: auth.session.userId,
        userName: auth.session.nama,
        websiteId: updated.id,
        websiteName: updated.nama,
        productId: '',
        productName: '-',
        jenisPerubahan: `Perbarui Konfigurasi Website`,
        dataSebelum: { adapterType: before.adapterType, catalogPath: before.catalogPath },
        dataSetelah: { adapterType: updated.adapterType, catalogPath: updated.catalogPath },
        timestampWib: nowWib(),
        commitSha: null,
        prUrl: null,
        statusPublikasi: 'berhasil_tayang',
        pesanError: '',
        rollbackOfId: null,
      });
      return updated;
    });
    return jsonResponse({ ok: true, website: result });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal memperbarui website.' },
      404
    );
  }
};

export const DELETE: APIRoute = async (context) => {
  const id = context.params.id ?? '';
  const auth = requireAuth(context, { permission: 'website:delete', websiteId: id });
  if ('error' in auth) return auth.error;

  try {
    await mutateStore((draft) => {
      const idx = draft.websites.findIndex((w) => w.id === id);
      if (idx === -1) throw new Error('Website tidak ditemukan.');
      const removed = draft.websites[idx];
      draft.websites.splice(idx, 1);
      draft.history.unshift({
        id: generateId('his'),
        userId: auth.session.userId,
        userName: auth.session.nama,
        websiteId: removed.id,
        websiteName: removed.nama,
        productId: '',
        productName: '-',
        jenisPerubahan: `Hapus Website (${removed.domain})`,
        dataSebelum: { domain: removed.domain },
        dataSetelah: null,
        timestampWib: nowWib(),
        commitSha: null,
        prUrl: null,
        statusPublikasi: 'berhasil_tayang',
        pesanError: '',
        rollbackOfId: null,
      });
    });
    return jsonResponse({ ok: true, message: 'Website berhasil dihapus.' });
  } catch (err) {
    return jsonResponse(
      { ok: false, error: err instanceof Error ? err.message : 'Gagal menghapus website.' },
      404
    );
  }
};
