#!/usr/bin/env node
/*
 * The user guide: articles in Markdown → marked screenshots of the running app → help.json (GET /api/help) and an
 * HTML page to share or print.
 *
 *   node tools/help/build.js                       text outputs only: help.json and index.html (no browser); the
 *                                                  pictures already in api/resources/help/shots are kept
 *   node tools/help/build.js --app URL [opts]      also take the pictures from the running web app (Playwright from
 *                                                  web/node_modules): the numbered markers are drawn on the elements
 *   node tools/help/build.js --check               fail if an output is out of date or a picture is missing; with
 *                                                  --app, also if a marker's element is missing or off screen.
 *                                                  Writes nothing. Run in CI.
 *   node tools/help/build.js --phone URL [opts]    also take the pictures of the phone sections from the running phone app
 *                                                  (its interface served in a browser, connected): --phone-state FILE
 *                                                  is its signed-in storage state
 *   --only a,b                                     pictures of these articles only (text outputs are always rebuilt)
 *   --org SLUG                                     the organization the routes open in (default: demo)
 *   --state FILE                                   a Playwright storage state of a signed-in user (web/tests/e2e
 *                                                  keeps one after auth.setup.ts): the app's pages need a session
 *   --articles DIR --out DIR                       other folders (the tool's own test uses these)
 *
 * A route is a route of the app inside the organization ("users", "reports") or a link ("#/locations/<uuid>?tab=users"
 * becomes /<org>/locations/<uuid>?tab=users).
 *
 * An article (docs/help/articles/<lang>/<id>.md when it serves no single module; a module's own in its folder,
 * api/app/Modules/<tier>/<group>/<Module>/Help/<lang>/<id>.md, where its front matter's module is that folder's name):
 *
 *   ---
 *   id: restore-from-trash                 the file name without .md, and the link: #/help/restore-from-trash
 *   title: Bring back something you deleted
 *   module: Trash                          its module (the folder's name for a module's own article)
 *   area: Your account                     the group on the Help page, in words (optional: else the module's name in words)
 *   screens: trash                         routes whose "How do I…" button lists this article (comma separated)
 *   who: Users with "Restore from trash"  the permission, in words
 *   related: find-records-in-a-list        other article ids (comma separated)
 *   order: 1                               place within its module (optional)
 *   ---
 *   Text in Markdown: ## headings, paragraphs, 1. and - lists, **bold**, `code`, > notes, [text](help:other-id) links.
 *   Write ① ② ③ in the text where the reader should look; they match the numbers drawn on the screenshot.
 *
 *   ::: shot route=trash                   route, or a link such as route=#/locations/ARU-01?tab=users
 *   > click main button:has-text("Group")  optional steps before the picture: click SEL · waitfor SEL · wait MS · hash #/…
 *   1 = main input[type=search]  Search what was deleted
 *   2 = main button:has-text("Restore")  Bring it back
 *   :::
 *
 *   A section "## On the phone" is the task in the phone app: its shots are taken from the phone app (390×844),
 *   and the phone app shows only articles that have one: their first paragraph, that section and See also, built into
 *   the app (phone/ui/src/app/help/: articles.json and the pictures). A line "::: everything" lists every other article
 *   by module, each with its first sentence (Everything you can do); on the phone only those it has.
 *
 *   Marker lines are "N = <Playwright selector><two or more spaces><what it is>". Options on the ::: line:
 *   phone=no (desktop only), desktop=no (phone only), phone-route=… (another route on a phone).
 *   A selector may differ on a phone: "1 = <desktop selector> || <phone selector>  Text".
 */
const fs = require('fs');
const path = require('path');

const L = { ROOT: path.resolve(__dirname, '../..') };
// the api's folder: api/, or the root in a product that is the api alone
L.API = fs.existsSync(path.join(L.ROOT, 'api/app')) ? path.join(L.ROOT, 'api') : L.ROOT;
const args = process.argv.slice(2);
const has = k => args.includes('--' + k);
const opt = (k, d) => { const i = args.indexOf('--' + k); return i > -1 ? args[i + 1] : d; };
const ART = path.resolve(opt('articles', path.join(L.ROOT, 'docs/help/articles')));
// each module's own articles (not with --articles, which reads one folder only)
const MODULES = path.join(L.API, 'app/Modules');
const moduleHelp = () => has('articles') || !fs.existsSync(MODULES) ? [] : fs.readdirSync(MODULES).flatMap(tier =>
  dirs(path.join(MODULES, tier)).flatMap(group => dirs(path.join(MODULES, tier, group)).map(m => ({ dir: path.join(MODULES, tier, group, m, 'Help'), module: m }))))
  .filter(h => fs.existsSync(h.dir));
function dirs(p) { return fs.existsSync(p) ? fs.readdirSync(p).filter(d => fs.statSync(path.join(p, d)).isDirectory()).sort() : []; }
// what the api serves (help.json, the pictures) lives in the api, so an api deployed or used alone has its guide;
// the one-page guide to share or print stays with the articles in docs/help. --out puts everything in one folder.
const OUT = path.resolve(opt('out', path.join(L.API, 'resources/help')));
const PAGE = has('out') ? 'index.html' : path.join(L.ROOT, 'docs/help/index.html');
// the page's pictures, relative to the page: the shots folder beside it, or the api's
const PICS = has('out') ? '' : path.relative(path.dirname(PAGE), OUT) + '/';
const APP = opt('app', ''), ORG = opt('org', 'demo'), STATE = opt('state', '');
const PHONE = opt('phone', ''), PHONE_STATE = opt('phone-state', '');
// the phone app's interface, when the product has one: its help is built into it, so it opens with no signal
const PHONE_UI = has('out') ? null : [path.join(L.ROOT, 'phone/ui'), path.join(L.ROOT, 'ui')].find(d => fs.existsSync(path.join(d, 'src/app')));
const PHONE_HELP = PHONE_UI && path.join(PHONE_UI, 'src/app/help');
const ONLY = (opt('only', '') || '').split(',').filter(Boolean);
const CHECK = has('check'), TEXT = !APP && !PHONE;
const COMBOS = { desktop: { viewport: { width: 1280, height: 900 }, minH: 420 }, phone: { viewport: { width: 390, height: 844 }, minH: 560 }, app: { viewport: { width: 390, height: 844 }, minH: 560 } };
const PHONE_HEADING = /^## On the phone[ \t]*$/m;
// every picture in both themes: the reader sees the one in the theme they read in (2026-11-25 review: a dark picture in a
// light article, a light one glaring in a dark one)
const THEMES = ['light', 'dark'];
const CIRCLED = '①②③④⑤⑥⑦⑧⑨';

/* ------------------------------------------------------------------ reading articles */
function readArticles() {
  const out = [];
  for (const { dir, module } of [{ dir: ART, module: null }, ...moduleHelp()]) for (const lang of dirs(dir)) {
    for (const f of fs.readdirSync(path.join(dir, lang)).filter(f => f.endsWith('.md')).sort()) {
      const file = path.join(dir, lang, f), src = fs.readFileSync(file, 'utf8');
      const m = src.match(/^---\n([\s\S]*?)\n---\n([\s\S]*)$/);
      if (!m) throw new Error(`${rel(file)}: starts with a --- front matter block`);
      const meta = Object.fromEntries(m[1].split('\n').filter(Boolean).map(l => { const i = l.indexOf(':'); return [l.slice(0, i).trim(), l.slice(i + 1).trim()]; }));
      const list = v => (v || '').split(',').map(s => s.trim()).filter(Boolean);
      const id = meta.id || f.slice(0, -3);
      if (id !== f.slice(0, -3)) throw new Error(`${rel(file)}: id "${id}" must match the file name`);
      for (const k of ['title', 'module', 'who']) if (!meta[k]) throw new Error(`${rel(file)}: front matter needs "${k}"`);
      if (module && meta.module !== module) throw new Error(`${rel(file)}: module "${meta.module}" must be its folder's, "${module}"`);
      if (out.some(o => o.lang === lang && o.id === id)) throw new Error(`${rel(file)}: another article is "${id}" too`);
      const a = { id, lang, file, title: meta.title, module: meta.module, area: meta.area || words(meta.module), who: meta.who, screens: list(meta.screens), related: list(meta.related), order: meta.order === undefined || meta.order === '' ? 99 : +meta.order, shots: [] };
      let body = m[2];
      const at = body.search(PHONE_HEADING);
      if (at > -1) { // its shots are taken from the phone app
        const rest = body.slice(at), end = rest.slice(1).search(/^## /m);
        const section = end > -1 ? rest.slice(0, end + 1) : rest;
        body = body.slice(0, at) + section.replace(/^::: shot\b ?/gm, '::: shot app=phone ') + (end > -1 ? rest.slice(end + 1) : '');
        a.phone = true;
      }
      a.body = parseShots(a, body);
      out.push(a);
    }
  }
  const ids = new Set(out.map(a => a.lang + '/' + a.id));
  for (const a of out) for (const r of a.related) if (!ids.has(a.lang + '/' + r)) throw new Error(`${rel(a.file)}: related "${r}" is not an article`);
  // a module with an article of order 0 (Everything you can do) comes first; the rest by name
  const first = new Set(out.filter(a => a.order === 0).map(a => a.lang + '/' + a.area));
  const rank = a => first.has(a.lang + '/' + a.area) ? 0 : 1;
  out.sort((x, y) => x.lang.localeCompare(y.lang) || rank(x) - rank(y) || x.area.localeCompare(y.area) || x.order - y.order || x.title.localeCompare(y.title));
  for (const a of out) {
    if (/^::: everything[ \t]*$/m.test(a.body)) a.phoneBody = everything(a, out, true);
    else if (a.phone) a.phoneBody = firstParagraph(a.body) + '\n\n' + phoneSection(a.body);
  }
  for (const a of out) a.body = everything(a, out);
  return out;
}
const rel = f => path.relative(L.ROOT, f);

/** A module's key in words, for a heading: "ApprovalDelegations" is "Approval delegations", "ApiKeys" "API keys". */
function words(key) {
  return key.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/\bApi\b/g, 'API').replace(/ (\w)/g, (_, c) => ' ' + c.toLowerCase()).replace(/\bapi\b/g, 'API');
}
/** The first paragraph of an article's text (no picture, heading or note). */
function firstParagraph(body) {
  return body.split(/\n\s*\n/).map(t => t.trim()).find(t => t && !t.startsWith('\u0000') && !t.startsWith('#') && !t.startsWith('>')) || '';
}
/** What the section "## On the phone" holds, without its heading. */
function phoneSection(body) {
  const rest = body.slice(body.search(PHONE_HEADING)).replace(PHONE_HEADING, ''), end = rest.search(/^## /m);
  return (end > -1 ? rest.slice(0, end) : rest).trim();
}
/** The first sentence of an article: what it is for, in its own words (the overview's lines). */
function firstSentence(a) {
  const para = firstParagraph(a.body);
  const one = para.replace(/\s+/g, ' ').match(/^.*?[.!?](?=\s|$)/);
  return (one ? one[0] : para).replace(/[①②③④⑤⑥⑦⑧⑨]/g, '').replace(/\s+/g, ' ').trim();
}
/**
 * A line "::: everything" becomes every other article of its language, by module, each with its first sentence, so
 * the overview is never behind. `phoneOnly`: only those with an "## On the phone" section (the phone app's own list).
 */
function everything(a, all, phoneOnly = false) {
  if (!/^::: everything[ \t]*$/m.test(a.body)) return a.body;
  const others = all.filter(o => o.lang === a.lang && o.id !== a.id && (!phoneOnly || o.phone || o.phoneBody));
  const list = [...new Set(others.map(o => o.area))].map(m => `### ${m}\n\n` + others.filter(o => o.area === m).map(o => `- [${o.title}](help:${o.id}): ${firstSentence(o)}`).join('\n')).join('\n\n');
  return a.body.replace(/^::: everything[ \t]*$/m, list);
}

function parseShots(a, body) {
  return body.replace(/^::: shot ?(.*)\n([\s\S]*?)^:::[ \t]*$/gm, (all, head, inner) => {
    const o = Object.fromEntries((head.match(/[\w-]+=\S+/g) || []).map(kv => kv.split(/=(.*)/s).slice(0, 2)));
    if (!o.route) throw new Error(`${rel(a.file)}: a shot needs route=`);
    const shot = { k: a.shots.length + 1, route: o.route, phoneRoute: o['phone-route'] || o.route, steps: [], marks: [], combos: o.app === 'phone' ? ['app'] : ['desktop', 'phone'].filter(c => o[c] !== 'no') };
    for (const line of inner.split('\n').map(l => l.trim()).filter(Boolean)) {
      let s;
      if ((s = line.match(/^>\s*(click|waitfor|wait|hash)\s+(.+)$/))) shot.steps.push({ act: s[1], arg: s[2] });
      else if ((s = line.match(/^(\d)\s*=\s*(.+?)\s{2,}(\S.*)$/))) { const [d, p] = s[2].split(/\s*\|\|\s*/); shot.marks.push({ n: +s[1], sel: { desktop: d, phone: p || d, app: d }, text: s[3] }); }
      else throw new Error(`${rel(a.file)} shot ${shot.k}: cannot read "${line}"`);
    }
    if (!shot.marks.length) throw new Error(`${rel(a.file)} shot ${shot.k}: no markers`);
    shot.marks.forEach((m, i) => { if (m.n !== i + 1) throw new Error(`${rel(a.file)} shot ${shot.k}: markers must be numbered 1, 2, 3… in order`); });
    a.shots.push(shot);
    return `\n\u0000SHOT${shot.k}\n`;
  });
}

/* ------------------------------------------------------------------ Markdown (the small subset articles use) */
const esc = s => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const mk = n => `<span class="mk">${n}</span>`;
function inline(s) {
  return esc(s)
    .replace(/`([^`]+)`/g, '<code>$1</code>')
    .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
    .replace(/\[([^\]]+)\]\(help:([\w-]+)\)/g, '<a href="#/help/$2" data-help="$2">$1</a>')
    .replace(/\[([^\]]+)\]\((https?:[^)]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>')
    .replace(new RegExp('[' + CIRCLED + ']', 'g'), c => mk(CIRCLED.indexOf(c) + 1));
}
const shotFile = (a, s, c, th) => `shots/${a.lang === 'en' ? '' : a.lang + '-'}${a.id}-${s.k}__${c}-${th}.png`;
function figure(a, s) {
  const alt = esc(`${a.title}: the screen with markers 1 to ${s.marks.length}`);
  const src = (c, th) => '@help/' + shotFile(a, s, c, th);
  // one picture per theme; the page shows the one in its theme (.shot-light / .shot-dark)
  const pic = th => s.combos.length === 2 ? `<picture class="shot-${th}"><source media="(max-width: 640px)" srcset="${src('phone', th)}"><img src="${src('desktop', th)}" alt="${alt}" loading="lazy"></picture>` : `<img class="shot-${th}" src="${src(s.combos[0], th)}" alt="${alt}" loading="lazy">`;
  return `<figure class="help-shot">${THEMES.map(pic).join('')}<ol class="help-marks">${s.marks.map(m => `<li>${mk(m.n)}<span>${inline(m.text)}</span></li>`).join('')}</ol></figure>`;
}
function render(a) {
  const html = [], para = [];
  let list = null;
  const flushP = () => { if (para.length) html.push(`<p>${inline(para.join(' '))}</p>`); para.length = 0; };
  const flushL = () => { if (list) html.push(`<${list.tag}>${list.items.map(i => `<li>${inline(i)}</li>`).join('')}</${list.tag}>`); list = null; };
  for (const raw of a.body.split('\n')) {
    const line = raw.trimEnd(); let m;
    if (!line.trim()) { flushP(); flushL(); continue; }
    if ((m = line.match(/^\u0000SHOT(\d+)$/))) { flushP(); flushL(); html.push(figure(a, a.shots[+m[1] - 1])); continue; }
    if ((m = line.match(/^(#{2,3}) (.+)$/))) { flushP(); flushL(); html.push(`<h${m[1].length}>${inline(m[2])}</h${m[1].length}>`); continue; }
    if ((m = line.match(/^> ?(.*)$/))) { flushP(); flushL(); html.push(`<p class="note">${inline(m[1])}</p>`); continue; }
    if ((m = line.match(/^(\d+)\. (.+)$/)) || (m = line.match(/^(-) (.+)$/))) {
      flushP(); const tag = m[1] === '-' ? 'ul' : 'ol';
      if (!list || list.tag !== tag) { flushL(); list = { tag, items: [] }; }
      list.items.push(m[2]); continue;
    }
    if (list && /^\s{2,}\S/.test(raw)) { list.items[list.items.length - 1] += ' ' + line.trim(); continue; }
    flushL(); para.push(line.trim());
  }
  flushP(); flushL();
  return html.join('\n');
}
// an inline tag (bold, code, a link) is part of its sentence: dropped without a space, or "**Overview**, or" read "Overview , or"
const plain = s => s.replace(/<\/?(?:strong|em|b|i|code|a|span|kbd)\b[^>]*>/g, '').replace(/<[^>]+>/g, ' ').replace(/&amp;/g, '&').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/\s+/g, ' ').trim();

/* ------------------------------------------------------------------ outputs */
/** Each line of Everything you can do names its article's module, so an app leaves out those of a module that is off. */
const tagLines = (html, arts, lang) => html.replace(/<li><a href="#\/help\/([\w-]+)" data-help="/g, (all, id) => { const o = arts.find(x => x.id === id && x.lang === lang); return o ? `<li data-module="${esc(o.module)}"><a href="#/help/${id}" data-help="` : all; });
function outputs(arts) {
  const json = arts.map(a => { const html = tagLines(render(a), arts, a.lang); return { id: a.id, lang: a.lang, title: a.title, module: a.module, area: a.area, who: a.who, screens: a.screens, related: a.related, summary: plain(html.split('</p>')[0] || ''), html, text: plain(html) }; });
  const out = { 'help.json': JSON.stringify(json, null, 1) + '\n', [PAGE]: page(json) };
  if (PHONE_HELP) { // only what the phone has; its pictures are beside it (shots/), the build puts them in the app
    const phone = arts.filter(a => a.phoneBody);
    const ids = new Set(phone.map(a => a.lang + '/' + a.id));
    out[path.join(PHONE_HELP, 'articles.json')] = JSON.stringify(phone.map(a => { const html = tagLines(render({ ...a, body: a.phoneBody }), arts, a.lang); return { id: a.id, lang: a.lang, title: a.title, module: a.module, area: a.area, who: a.who, related: a.related.filter(r => ids.has(a.lang + '/' + r)), summary: plain(html.split('</p>')[0] || ''), html, text: plain(html) }; }), null, 1) + '\n';
  }
  return out;
}

function page(json) {
  const langs = [...new Set(json.map(a => a.lang))];
  const mods = [...new Set(json.filter(a => a.lang === langs[0]).map(a => a.area))];
  const toc = langs.map(lang => `<nav class="toc" data-lang="${lang}">${langs.length > 1 ? `<h2>${lang}</h2>` : ''}${[...new Set(json.filter(a => a.lang === lang).map(a => a.area))].map(m => `<div><h3>${esc(m)}</h3><ul>${json.filter(a => a.lang === lang && a.area === m).map(a => `<li data-art="${a.lang}/${a.id}"><a href="#${a.lang}-${a.id}">${esc(a.title)}</a></li>`).join('')}</ul></div>`).join('')}</nav>`).join('');
  const arts = json.map(a => `<article id="${a.lang}-${a.id}" data-art="${a.lang}/${a.id}" data-text="${esc((a.title + ' ' + a.module + ' ' + a.text).toLowerCase())}"><p class="mod">${esc(a.area)}</p><h2>${esc(a.title)}</h2><p class="who">Who can do this: ${esc(a.who)}</p>${a.html.replace(/@help\//g, PICS).replace(/href="#\/help\/([\w-]+)" data-help="[\w-]+"/g, `href="#${a.lang}-$1"`)}${a.related.length ? `<p class="related">See also: ${a.related.map(r => { const t = json.find(x => x.id === r && x.lang === a.lang); return `<a href="#${a.lang}-${r}">${esc(t.title)}</a>`; }).join(' · ')}</p>` : ''}</article>`).join('\n');
  return `<!doctype html>
<html lang="${langs[0] || 'en'}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Help and guides</title>
<!-- GENERATED by tools/help/build.js. Edit docs/help/articles and run the tool. -->
<style>
:root{--bg:#fff;--fg:#0a0a0a;--muted:#6b7280;--card:#fafafa;--border:#e5e7eb;--accent:#0f766e;--mk:#ea580c}
@media (prefers-color-scheme:dark){:root{--bg:#0a0a0a;--fg:#f5f5f5;--muted:#a1a1aa;--card:#131316;--border:#27272a;--accent:#2dd4bf}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:16px/1.6 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
header{position:sticky;top:0;z-index:2;background:var(--bg);border-bottom:1px solid var(--border);padding:12px 16px}
header .in{max-width:1100px;margin:0 auto;display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center}
header h1{font-size:18px;margin:0;flex:1 1 auto}
input[type=search]{flex:1 1 260px;max-width:420px;font:inherit;padding:8px 12px;border:1px solid var(--border);border-radius:8px;background:var(--card);color:var(--fg)}
.wrap{max-width:1100px;margin:0 auto;padding:16px;display:grid;gap:24px}
@media (min-width:900px){.wrap{grid-template-columns:260px minmax(0,1fr)}.toc{position:sticky;top:76px;align-self:start;max-height:calc(100vh - 96px);overflow:auto}}
.toc h3{font-size:12px;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);margin:16px 0 4px}.toc ul{list-style:none;margin:0;padding:0}.toc a{display:block;padding:4px 0;color:var(--fg);text-decoration:none}.toc a:hover{color:var(--accent)}
article{border:1px solid var(--border);border-radius:14px;padding:20px;margin-bottom:24px;background:var(--bg);min-width:0}
article h2{margin:0 0 4px;font-size:22px}article h3{font-size:17px;margin:20px 0 6px}.mod{margin:0;color:var(--accent);font-size:13px;font-weight:600}.who{margin:0 0 12px;color:var(--muted);font-size:14px}
.note{border-left:3px solid var(--accent);background:var(--card);padding:8px 12px;border-radius:6px}
code{font:13px/1.4 ui-monospace,Menlo,monospace;background:var(--card);border:1px solid var(--border);border-radius:4px;padding:1px 4px}
a{color:var(--accent)}.related{font-size:14px;color:var(--muted)}
.mk{display:inline-grid;place-items:center;width:22px;height:22px;border-radius:50%;background:var(--mk);color:#fff;font-size:12px;font-weight:700;vertical-align:1px;margin:0 2px}
.help-shot{margin:16px 0;border:1px solid var(--border);border-radius:12px;overflow:hidden;background:var(--card)}
.help-shot img{display:block;width:100%;height:auto}
.help-shot .shot-dark{display:none}@media (prefers-color-scheme:dark){.help-shot .shot-light{display:none}.help-shot .shot-dark{display:block}}
.help-marks{list-style:none;margin:0;padding:10px 14px;display:grid;gap:6px;border-top:1px solid var(--border);font-size:14px}.help-marks li{display:flex;gap:8px;align-items:flex-start}
.empty{color:var(--muted)}
</style></head><body>
<header><div class="in"><h1>Help and guides</h1><input type="search" placeholder="Search the guides" aria-label="Search the guides"></div></header>
<div class="wrap">${toc}<main>${arts}<p class="empty" hidden>No guide matches. Try fewer words.</p></main></div>
<script>
const q=document.querySelector('input[type=search]');
q.addEventListener('input',()=>{const w=q.value.toLowerCase().split(/\\s+/).filter(Boolean);let n=0;
document.querySelectorAll('article').forEach(a=>{const on=w.every(x=>a.dataset.text.includes(x));a.hidden=!on;n+=on;document.querySelectorAll('.toc li[data-art="'+a.dataset.art+'"]').forEach(l=>l.hidden=!on)});
document.querySelector('.empty').hidden=n>0});
</script></body></html>
`;
}

/* ------------------------------------------------------------------ screenshots with numbered markers */
// an app that polls (notifications, a running job) is never network-idle: wait a little for it, then go on
const settle = p => p.waitForLoadState('networkidle', { timeout: 5000 }).catch(() => {});
async function shoot(arts) {
  const { chromium } = require(path.join(L.ROOT, 'web/node_modules/playwright'));
  const b = await chromium.launch(); const errors = [];
  const url = (r, c) => (c === 'app' ? PHONE : APP).replace(/\/$/, '') + '/' + ORG + '/' + r.replace(/^#?\/?/, '');
  for (const a of arts) for (const s of a.shots) for (const c of s.combos.filter(c => c === 'app' ? PHONE : APP)) for (const th of THEMES) {
    const where = `${rel(a.file)} shot ${s.k} (${c}, ${th})`;
    const ctx = await b.newContext({ viewport: COMBOS[c].viewport, colorScheme: th, reducedMotion: 'reduce', ...((c === 'app' ? PHONE_STATE : STATE) ? { storageState: c === 'app' ? PHONE_STATE : STATE } : {}) });
    const p = await ctx.newPage(); const pageErrs = [];
    p.on('pageerror', e => pageErrs.push(e.message));
    const route = c === 'phone' ? s.phoneRoute : s.route;
    try {
      await p.goto(url(route, c)); await settle(p); await p.waitForTimeout(c === 'app' ? 1200 : 600);
      for (const st of s.steps) {
        if (st.act === 'click') await p.locator(st.arg).filter({ visible: true }).first().click({ timeout: 4000 });
        else if (st.act === 'waitfor') await p.waitForSelector(st.arg, { timeout: 8000 });
        else if (st.act === 'wait') await p.waitForTimeout(+st.arg);
        else if (st.act === 'hash') { await p.goto(url(st.arg, c)); await settle(p); }
        await p.waitForTimeout(450);
      }
    } catch (e) { errors.push(`${where}: a step failed: ${e.message.split('\n')[0]}`); await ctx.close(); continue; }
    const locs = s.marks.map(m => p.locator(m.sel[c]).filter({ visible: true }).first());
    let ok = true;
    for (const [i, l] of locs.entries()) if (!(await l.count())) { errors.push(`${where}: marker ${i + 1} "${s.marks[i].sel[c]}" matches nothing on the screen`); ok = false; }
    if (!ok) { await ctx.close(); continue; }
    const vp = COMBOS[c].viewport;
    const boxes = async () => Promise.all(locs.map(l => l.boundingBox()));
    const inView = bs => bs.every(r => r && r.y >= 0 && r.y + r.height <= vp.height && r.x >= -1 && r.x < vp.width - 20);   // wider than the screen (a tab strip that scrolls) is fine: the ring is clipped
    await locs[0].scrollIntoViewIfNeeded(); await p.waitForTimeout(250);
    let bs = await boxes();
    if (!inView(bs)) { await locs[0].evaluate(e => e.scrollIntoView({ block: 'start' })); await p.waitForTimeout(250); bs = await boxes(); }
    if (!inView(bs)) { errors.push(`${where}: the markers do not fit on one screen; split the shot in two`); await ctx.close(); continue; }
    if (pageErrs.length) errors.push(`${where}: the page had errors: ${pageErrs.join(' | ')}`);
    if (!CHECK) {
      await p.evaluate(list => {
        const root = document.createElement('div'); root.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:2147483647';
        for (const b of list) {
          const ring = document.createElement('div');
          const l = Math.max(2, b.x - 4), w = Math.min(innerWidth - 2, b.x + b.width + 4) - l;
          ring.style.cssText = `position:absolute;left:${l}px;top:${b.y - 4}px;width:${w}px;height:${b.height + 8}px;border:2.5px solid #ea580c;border-radius:9px;box-shadow:0 0 0 2px rgba(255,255,255,.9)`;
          const dot = document.createElement('div'); dot.textContent = b.n;
          dot.style.cssText = `position:absolute;left:${Math.max(2, Math.min(innerWidth - 30, b.x - 22))}px;top:${Math.max(2, Math.min(innerHeight - 30, b.y - 22))}px;width:26px;height:26px;border-radius:50%;background:#ea580c;color:#fff;font:700 14px/26px Geist,system-ui,sans-serif;text-align:center;box-shadow:0 0 0 2px #fff,0 2px 6px rgba(0,0,0,.35)`;
          root.append(ring, dot);
        }
        document.body.appendChild(root);
      }, bs.map((r, i) => ({ ...r, n: i + 1 })));
      const top = Math.min(...bs.map(r => r.y)), bottom = Math.max(...bs.map(r => r.y + r.height));
      let y0 = Math.max(0, top - 90), y1 = Math.min(vp.height, bottom + 90);
      // in the screen's top third, start at the top: a picture whose edge cuts through the header, the breadcrumb or the
      // sidebar's organization reads as broken (2026-11-25 review)
      if (y0 < vp.height / 3) y0 = 0;
      const minH = COMBOS[c].minH; if (y1 - y0 < minH) { const grow = minH - (y1 - y0); y0 = Math.max(0, y0 - grow / 2); y1 = Math.min(vp.height, y0 + minH); y0 = Math.max(0, y1 - minH); }
      const file = path.join(OUT, shotFile(a, s, c, th));
      fs.mkdirSync(path.dirname(file), { recursive: true });
      await p.screenshot({ path: file, clip: { x: 0, y: Math.round(y0), width: vp.width, height: Math.round(y1 - y0) } });
      if (c === 'app' && PHONE_HELP) { const inApp = path.join(PHONE_HELP, shotFile(a, s, c, th)); fs.mkdirSync(path.dirname(inApp), { recursive: true }); fs.copyFileSync(file, inApp); }
      console.log('shot', path.relative(OUT, file));
    }
    await ctx.close();
  }
  await b.close();
  return errors;
}

/* ------------------------------------------------------------------ main */
(async () => {
  let arts;
  try { arts = readArticles(); } catch (e) { console.error('✗ ' + e.message); process.exit(1); }
  const outs = outputs(arts);
  const errors = [];
  if (CHECK) {
    for (const [name, body] of Object.entries(outs)) {
      const f = path.isAbsolute(name) ? name : path.join(OUT, name);
      if (!fs.existsSync(f) || fs.readFileSync(f, 'utf8') !== body) errors.push(`${rel(f)} is out of date: run node tools/help/build.js`);
    }
    for (const a of arts) for (const s of a.shots) for (const c of s.combos) for (const th of THEMES) if (c === 'app' && PHONE_HELP && fs.existsSync(path.join(OUT, shotFile(a, s, c, th))) && !(fs.existsSync(path.join(PHONE_HELP, shotFile(a, s, c, th))) && fs.readFileSync(path.join(PHONE_HELP, shotFile(a, s, c, th))).equals(fs.readFileSync(path.join(OUT, shotFile(a, s, c, th)))))) errors.push(`${rel(a.file)} shot ${s.k} (${c}, ${th}): the phone app's copy is missing or old: run node tools/help/build.js --phone <url> --phone-state <file> --only ${a.id}`);
    for (const a of arts) for (const s of a.shots) for (const c of s.combos) for (const th of THEMES) if (!fs.existsSync(path.join(OUT, shotFile(a, s, c, th)))) errors.push(`${rel(a.file)} shot ${s.k} (${c}, ${th}): no screenshot yet: run node tools/help/build.js --app <url> --state <file> --only ${a.id}`);
  } else {
    fs.mkdirSync(OUT, { recursive: true });
    for (const [name, body] of Object.entries(outs)) { const f = path.isAbsolute(name) ? name : path.join(OUT, name); fs.mkdirSync(path.dirname(f), { recursive: true }); fs.writeFileSync(f, body); }
  }
  if (!TEXT) errors.push(...await shoot(arts.filter(a => !ONLY.length || ONLY.includes(a.id))));
  if (errors.length) { errors.forEach(e => console.error('✗ ' + e)); process.exit(1); }
  console.log(`✓ ${arts.length} help articles, ${arts.reduce((n, a) => n + a.shots.length, 0)} marked shots${CHECK ? (TEXT ? ': pictures present, outputs up to date (markers not checked without --app)' : ': every marker found, outputs up to date') : ''}`);
})();
