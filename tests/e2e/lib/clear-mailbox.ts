/**
 * Mazání schránky smtp4dev bez závislosti na Playwrighti (node:test).
 * Image rnwood/smtp4dev:v3 (3.16.1) na DELETE /api/Messages vrací 405.
 * Maže se DELETE /api/Messages/{id}. GET vrací stránku (výchozí pageSize 5,
 * tělo je pole nebo results), proto se seznam čte znovu, dokud není prázdný.
 */

type MailResponse = {
  ok(): boolean;
  status(): number;
  json(): Promise<unknown>;
};

export type MailboxRequest = {
  get(url: string): Promise<MailResponse>;
  delete(url: string): Promise<MailResponse>;
};

function apiBase(): string {
  return (process.env.SMTP4DEV_API_URL ?? 'http://localhost:5000').replace(/\/$/, '');
}

function messageList(data: unknown): Array<{ id?: string }> {
  const body = data as { results?: unknown; items?: unknown };
  const list = Array.isArray(data) ? data : (body.results ?? body.items ?? []);
  if (!Array.isArray(list)) {
    throw new Error('smtp4dev nevrátil seznam zpráv.');
  }
  return list as Array<{ id?: string }>;
}

export async function clearMailbox(request: MailboxRequest): Promise<void> {
  const removed = new Set<string>();
  for (;;) {
    const listed = await request.get(`${apiBase()}/api/Messages`);
    if (!listed.ok()) {
      throw new Error(`smtp4dev GET /api/Messages vrátilo stav ${listed.status()}.`);
    }
    const messages = messageList(await listed.json());
    if (messages.length === 0) {
      return;
    }
    for (const message of messages) {
      const id = message.id;
      if (typeof id !== 'string' || id === '') {
        throw new Error('smtp4dev zpráva nemá id.');
      }
      if (removed.has(id)) {
        throw new Error(`smtp4dev DELETE /api/Messages/${id} zprávu nesmazalo.`);
      }
      removed.add(id);
      const deleted = await request.delete(`${apiBase()}/api/Messages/${encodeURIComponent(id)}`);
      if (!deleted.ok()) {
        throw new Error(`smtp4dev DELETE /api/Messages/${id} vrátilo stav ${deleted.status()}.`);
      }
    }
  }
}
