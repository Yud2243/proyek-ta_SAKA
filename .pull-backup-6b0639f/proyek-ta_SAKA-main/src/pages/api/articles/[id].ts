import type { APIRoute } from 'astro';
import { z } from 'zod';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { hasWebsitePermission } from '@/lib/auth/rbac';
import { ArticleSchema } from '@/lib/schemas';
import { mutateStore, readStore } from '@/lib/storage';
import { nowIso, slugify } from '@/lib/utils/format';

const UpdateInput = z.object({ title: z.string().min(3).max(200).optional(), slug: z.string().min(2).optional(), content: z.string().optional(), metaTitle: z.string().optional(), metaDescription: z.string().optional(), author: z.string().optional(), reviewer: z.string().optional(), category: z.string().optional(), tags: z.array(z.string()).optional(), coverImage: z.string().optional(), altText: z.string().optional(), schemaJsonLd: z.string().optional(), status: z.enum(['draft', 'menunggu_konfirmasi']).optional() });

export const GET: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'article:read', requireCsrf: false }); if ('error' in auth) return auth.error;
  const article = (await readStore()).articles.find((a) => a.id === context.params.id);
  if (!article) return jsonResponse({ ok: false, error: 'Artikel tidak ditemukan.' }, 404);
  if (!hasWebsitePermission(auth.session, article.websiteId, 'article:read')) return jsonResponse({ ok: false, error: 'Akses ditolak.' }, 403);
  return jsonResponse({ ok: true, article });
};
export const PUT: APIRoute = async (context) => {
  const auth = requireAuth(context, { permission: 'article:update' }); if ('error' in auth) return auth.error;
  const parsed = UpdateInput.safeParse(await context.request.json().catch(() => null)); if (!parsed.success) return jsonResponse({ ok: false, error: 'Data artikel tidak valid.' }, 400);
  try { const { result } = await mutateStore((draft) => { const index = draft.articles.findIndex((a) => a.id === context.params.id); if (index < 0) throw new Error('Artikel tidak ditemukan.'); const current = draft.articles[index]; if (!hasWebsitePermission(auth.session, current.websiteId, 'article:update')) throw new Error('Izin memperbarui artikel tidak tersedia.'); const slug = parsed.data.slug ? slugify(parsed.data.slug) : current.slug; if (draft.articles.some((a) => a.id !== current.id && a.websiteId === current.websiteId && a.slug === slug)) throw new Error('Slug artikel sudah digunakan.'); const updated = ArticleSchema.parse({ ...current, ...parsed.data, slug, modifiedAt: nowIso(), updatedAt: nowIso() }); draft.articles[index] = updated; return updated; }); return jsonResponse({ ok: true, article: result }); } catch (error) { return jsonResponse({ ok: false, error: error instanceof Error ? error.message : 'Gagal memperbarui artikel.' }, 400); }
};
export const DELETE: APIRoute = async (context) => { const auth = requireAuth(context, { permission: 'article:delete' }); if ('error' in auth) return auth.error; try { await mutateStore((draft) => { const index = draft.articles.findIndex((a) => a.id === context.params.id); if (index < 0) throw new Error('Artikel tidak ditemukan.'); if (!hasWebsitePermission(auth.session, draft.articles[index].websiteId, 'article:delete')) throw new Error('Izin menghapus artikel tidak tersedia.'); draft.articles.splice(index, 1); }); return jsonResponse({ ok: true }); } catch (error) { return jsonResponse({ ok: false, error: error instanceof Error ? error.message : 'Gagal menghapus artikel.' }, 400); } };
