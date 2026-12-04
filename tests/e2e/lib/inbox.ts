import { expect, type APIRequestContext } from '@playwright/test';

import { assertHtmlHas } from './mail-address';

/**
 * Čtení schránky smtp4dev pro druhou vlnu. Tělo, heslo ani token se do hlášky nedostanou.
 * Seznam se čte po stránkách: výchozí pageSize smtp4dev je 5.
 */

export type MailView = {
  subject: string;
  from: string;
  to: string;
  cc: string;
  bcc: string;
  html: string;
};

type Summary = { id?: string; subject?: string; to?: unknown };

function smtpBase(): string {
  return (process.env.SMTP4DEV_API_URL ?? 'http://localhost:5000').replace(/\/$/, '');
}

function asList(data: unknown): Summary[] {
  const body = data as { results?: unknown; items?: unknown };
  const list = Array.isArray(data) ? data : (body.results ?? body.items ?? []);
  if (!Array.isArray(list)) {
    throw new Error('smtp4dev nevrátil seznam zpráv.');
  }
  return list as Summary[];
}

async function listSummaries(request: APIRequestContext): Promise<Summary[]> {
  const all: Summary[] = [];
  for (let page = 1; page <= 20; page++) {
    const res = await request.get(`${smtpBase()}/api/Messages?page=${page}&pageSize=50`);
    if (!res.ok()) {
      throw new Error(`smtp4dev GET /api/Messages vrátilo stav ${res.status()}.`);
    }
    const data = await res.json();
    const list = asList(data);
    all.push(...list);
    if (Array.isArray(data)) {
      return all;
    }
    const pageCount = Number((data as { pageCount?: unknown }).pageCount ?? 1);
    if (list.length === 0 || page >= pageCount) {
      return all;
    }
  }
  return all;
}

function recipientMatches(to: unknown, email: string): boolean {
  return JSON.stringify(to ?? '').toLowerCase().includes(email.toLowerCase());
}

function textOf(value: unknown): string {
  if (typeof value === 'string') {
    return value;
  }
  if (value == null) {
    return '';
  }
  return JSON.stringify(value);
}

async function htmlOf(request: APIRequestContext, id: string, msg: { parts?: Array<{ contentType?: string; body?: string }> }): Promise<string> {
  const htmlRes = await request.get(`${smtpBase()}/api/Messages/${encodeURIComponent(id)}/html`);
  if (htmlRes.ok()) {
    const text = await htmlRes.text();
    const trimmed = text.trim();
    if (trimmed.startsWith('"')) {
      try {
        const parsed = JSON.parse(trimmed) as unknown;
        if (typeof parsed === 'string') {
          return parsed;
        }
      } catch {
        // tělo je HTML, ne JSON řetězec
      }
    }
    return text;
  }
  for (const part of msg.parts ?? []) {
    const type = String(part.contentType ?? '');
    if (type.includes('html') && typeof part.body === 'string') {
      return part.body;
    }
  }
  throw new Error('smtp4dev zpráva nemá HTML tělo.');
}

async function loadMail(request: APIRequestContext, id: string): Promise<MailView> {
  const res = await request.get(`${smtpBase()}/api/Messages/${encodeURIComponent(id)}`);
  if (!res.ok()) {
    throw new Error(`smtp4dev zpráva vrátila stav ${res.status()}.`);
  }
  const msg = await res.json() as {
    subject?: unknown;
    from?: unknown;
    to?: unknown;
    cc?: unknown;
    bcc?: unknown;
    parts?: Array<{ contentType?: string; body?: string }>;
  };
  return {
    subject: textOf(msg.subject),
    from: textOf(msg.from),
    to: textOf(msg.to),
    cc: textOf(msg.cc),
    bcc: textOf(msg.bcc),
    html: await htmlOf(request, id, msg),
  };
}

function matching(list: Summary[], email: string, subjectPart: string): Summary[] {
  return list.filter((message) => {
    if (!message.id) {
      return false;
    }
    return String(message.subject ?? '').includes(subjectPart) && recipientMatches(message.to, email);
  });
}

export async function countMails(request: APIRequestContext, email: string, subjectPart: string): Promise<number> {
  const list = await listSummaries(request);
  return matching(list, email, subjectPart).length;
}

export async function waitForMail(request: APIRequestContext, email: string, subjectPart: string): Promise<MailView> {
  let found: MailView | undefined;
  await expect.poll(async () => {
    const list = await listSummaries(request);
    const hit = matching(list, email, subjectPart)[0];
    if (!hit?.id) {
      return false;
    }
    found = await loadMail(request, hit.id);
    return true;
  }, { timeout: 20_000, intervals: [500, 1000, 2000] }).toBeTruthy();
  if (!found) {
    throw new Error('smtp4dev zprávu nenašlo.');
  }
  return found;
}

export async function waitForMailCount(
  request: APIRequestContext,
  email: string,
  subjectPart: string,
  count: number,
): Promise<MailView[]> {
  let views: MailView[] = [];
  await expect.poll(async () => {
    const list = matching(await listSummaries(request), email, subjectPart);
    if (list.length !== count) {
      return list.length;
    }
    const loaded: MailView[] = [];
    for (const message of list) {
      if (!message.id) {
        throw new Error('smtp4dev zpráva nemá id.');
      }
      loaded.push(await loadMail(request, message.id));
    }
    views = loaded;
    return loaded.length;
  }, { timeout: 20_000, intervals: [500, 1000, 2000] }).toBe(count);
  return views;
}

/** Krátce po odpovědi serveru: mail, který neměl odejít, ve schránce není. */
export async function assertNoMail(request: APIRequestContext, email: string, subjectPart: string): Promise<void> {
  const deadline = Date.now() + 5_000;
  for (;;) {
    const count = await countMails(request, email, subjectPart);
    if (count !== 0) {
      throw new Error(`Pro ${email} ve schránce je ${count} zpráv, žádná neměla odejít.`);
    }
    if (Date.now() >= deadline) {
      return;
    }
    await new Promise((resolve) => setTimeout(resolve, 500));
  }
}

export function assertMailText(html: string, needle: string, what: string): void {
  assertHtmlHas(html, needle, what);
}
