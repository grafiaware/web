import assert from 'node:assert/strict';
import test from 'node:test';
import { appPathFromMail, loginNameFromDoneMail } from './mail-path.ts';
import { clearMailbox } from './clear-mailbox.ts';

test('z odkazu v mailu zůstane jen cesta, host se zahodí', () => {
  const html = '<a href="https://ps.dev.local/auth/v1/confirm/abc123?x=1">Dokončit registraci</a>';
  assert.equal(appPathFromMail(html, '/auth/v1/confirm/'), '/auth/v1/confirm/abc123?x=1');
});

test('entita &amp; v href se dekóduje', () => {
  const html = '<a href="https://web/auth/v1/loginlink/tok&amp;kept=1">Přihlásit se</a>';
  assert.equal(appPathFromMail(html, '/auth/v1/loginlink/'), '/auth/v1/loginlink/tok&kept=1');
});

test('chybějící odkaz neprozradí tělo mailu', () => {
  assert.throws(() => appPathFromMail('<p>nic</p>', '/auth/v1/confirm/'), /chybí očekávaný odkaz/);
});

test('jméno z mailu o dokončení', () => {
  const html = 'Vaše přihlašovací jméno je <b>e2e_a1_jan</b> – uveďte ho';
  assert.equal(loginNameFromDoneMail(html), 'e2e_a1_jan');
});

type Stored = { id?: string };

function mailbox(initial: Stored[], shape: 'results' | 'array', fail?: { get?: number; delete?: number }) {
  const pageSize = 5;
  let items = initial.map((message) => ({ ...message }));
  const calls: string[] = [];
  const request = {
    async get(url: string) {
      calls.push(`GET ${url}`);
      const status = fail?.get ?? 200;
      return {
        ok: () => status >= 200 && status < 300,
        status: () => status,
        async json() {
          const page = items.slice(0, pageSize);
          return shape === 'array' ? page : { results: page };
        },
      };
    },
    async delete(url: string) {
      calls.push(`DELETE ${url}`);
      const status = fail?.delete ?? 200;
      if (status >= 200 && status < 300) {
        const id = decodeURIComponent(url.slice(url.lastIndexOf('/') + 1));
        items = items.filter((message) => message.id !== id);
      }
      return {
        ok: () => status >= 200 && status < 300,
        status: () => status,
        async json() {
          return {};
        },
      };
    },
  };
  return { request, calls };
}

async function withSmtp(run: () => Promise<void>): Promise<void> {
  const previous = process.env.SMTP4DEV_API_URL;
  process.env.SMTP4DEV_API_URL = 'http://mail.test';
  try {
    await run();
  } finally {
    if (previous === undefined) {
      delete process.env.SMTP4DEV_API_URL;
    } else {
      process.env.SMTP4DEV_API_URL = previous;
    }
  }
}

test('prázdná schránka je úspěch a kolekce se nemaže', async () => {
  await withSmtp(async () => {
    const box = mailbox([], 'results');
    await clearMailbox(box.request);
    assert.deepEqual(box.calls, ['GET http://mail.test/api/Messages']);
  });
});

test('zprávy z results i z pole se mažou po id', async () => {
  await withSmtp(async () => {
    for (const shape of ['results', 'array'] as const) {
      const box = mailbox([{ id: 'm1' }, { id: 'm2' }], shape);
      await clearMailbox(box.request);
      assert.deepEqual(box.calls, [
        'GET http://mail.test/api/Messages',
        'DELETE http://mail.test/api/Messages/m1',
        'DELETE http://mail.test/api/Messages/m2',
        'GET http://mail.test/api/Messages',
      ]);
    }
  });
});

test('smaže i zprávy za první stránkou (pageSize 5)', async () => {
  await withSmtp(async () => {
    const ids = ['a', 'b', 'c', 'd', 'e', 'f'];
    const box = mailbox(ids.map((id) => ({ id })), 'results');
    await clearMailbox(box.request);
    const deleted = box.calls.filter((call) => call.startsWith('DELETE '));
    assert.deepEqual(deleted, ids.map((id) => `DELETE http://mail.test/api/Messages/${id}`));
  });
});

test('nenulový stav GET nebo DELETE shodí mazání', async () => {
  await withSmtp(async () => {
    const getFail = mailbox([{ id: 'm1' }], 'results', { get: 405 });
    await assert.rejects(() => clearMailbox(getFail.request), /GET \/api\/Messages vrátilo stav 405/);
    assert.deepEqual(getFail.calls, ['GET http://mail.test/api/Messages']);

    const deleteFail = mailbox([{ id: 'm1' }], 'results', { delete: 500 });
    await assert.rejects(
      () => clearMailbox(deleteFail.request),
      /DELETE \/api\/Messages\/m1 vrátilo stav 500/,
    );
  });
});

test('zpráva bez id shodí mazání', async () => {
  await withSmtp(async () => {
    const box = mailbox([{}], 'results');
    await assert.rejects(() => clearMailbox(box.request), /nemá id/);
    assert.equal(box.calls.some((call) => call.startsWith('DELETE ')), false);
  });
});
