import type { APIRoute } from 'astro';
import { auditRepositoryContent, getCatalogAdapter } from '@/lib/adapters';
import { jsonResponse, requireAuth } from '@/lib/auth/guard';
import { testGitHubConnection } from '@/lib/github/client';
import { mutateStore, readStore } from '@/lib/storage';
import { nowIso, sanitizeProductForPublic } from '@/lib/utils/format';

export const POST: APIRoute = async (context) => {
  const id = context.params.id ?? '';
  const auth = requireAuth(context, { permission: 'website:test_connection', websiteId: id });
  if ('error' in auth) return auth.error;

  const store = await readStore();
  const website = store.websites.find((w) => w.id === id);
  if (!website) {
    return jsonResponse({ ok: false, error: 'Website tidak ditemukan.' }, 404);
  }

  const hasToken = Boolean(process.env.GITHUB_TOKEN && process.env.GITHUB_TOKEN.trim().length > 0);

  // Jika mode demo tanpa GITHUB_TOKEN, lakukan audit simulasi berdasarkan adapterType website
  if (website.isDemo && !hasToken) {
    const demoProducts = store.products
      .filter((p) => p.websiteId === website.id)
      .map(sanitizeProductForPublic);

    let simulatedRaw = '';
    if (website.adapterType === 'astro-component') {
      simulatedRaw = `---\n// Hardcoded Astro component\n---\n<div>Produk hardcoded</div>`;
    } else if (website.adapterType === 'html-static') {
      simulatedRaw = `<html><body><div class="product">Produk Statis</div></body></html>`;
    } else {
      simulatedRaw = getCatalogAdapter(website.adapterType).serialize(demoProducts);
    }

    const audit = auditRepositoryContent(website.adapterType, simulatedRaw, website.catalogPath);
    const nextStatus = audit.compatible ? 'terhubung' : 'perlu_konfigurasi';
    const statusDetail = audit.compatible
      ? `[Mode Demo] Terhubung & kompatibel (${audit.detectedProductCount} produk terdeteksi via adapter ${website.adapterType}).`
      : `Perlu Konfigurasi: ${audit.warnings.join(' ')}`;

    await mutateStore((draft) => {
      const target = draft.websites.find((w) => w.id === id);
      if (target) {
        target.connectionStatus = nextStatus;
        target.statusDetail = statusDetail;
        target.lastCheckedAt = nowIso();
        target.updatedAt = nowIso();
      }
    });

    return jsonResponse({
      ok: true,
      connection: {
        ok: audit.compatible,
        status: nextStatus,
        detail: statusDetail,
        branchExists: true,
        catalogExists: true,
        permissions: { push: true, pull: true },
        latestCommitSha: website.lastCommitSha,
      },
      audit,
    });
  }

  // Pengujian GitHub REST API nyata
  const conn = await testGitHubConnection(website);
  let audit = null;

  if (conn.ok && conn.rawCatalogContent !== null) {
    audit = auditRepositoryContent(website.adapterType, conn.rawCatalogContent, website.catalogPath);
  }

  const finalStatus = !conn.ok
    ? conn.status
    : audit && !audit.compatible
      ? 'perlu_konfigurasi'
      : 'terhubung';

  const finalDetail =
    audit && !audit.compatible
      ? `Perlu Konfigurasi: ${audit.warnings.join(' ')}`
      : conn.detail;

  await mutateStore((draft) => {
    const target = draft.websites.find((w) => w.id === id);
    if (target) {
      target.connectionStatus = finalStatus;
      target.statusDetail = finalDetail;
      target.lastCheckedAt = nowIso();
      if (conn.latestCommitSha) target.lastCommitSha = conn.latestCommitSha;
      target.updatedAt = nowIso();
    }
  });

  return jsonResponse({
    ok: true,
    connection: {
      ...conn,
      status: finalStatus,
      detail: finalDetail,
      rawCatalogContent: undefined,
    },
    audit,
  });
};
