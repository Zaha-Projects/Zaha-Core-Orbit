// Builds <guide>/<guide.json html>: every chapter in one right-to-left page, images embedded as data
// URIs and Mermaid diagrams pre-rendered to static SVG (no script, works offline). Run by `run.sh --html-only`
// (or at the end of run.sh):  node build-html.mjs <guide folder>
//
// It also checks the Markdown: every image path and every link to another chapter or anchor must resolve. Any broken
// reference stops the build with exit code 1.
import fs from 'node:fs';
import path from 'node:path';
import { Marked } from 'marked';
import { chromium } from 'playwright-core';

const GUIDE = process.argv[2] ?? '/guide';
// tools/guide.json: { "html": "<output file>", "title": "<page title>", "chapters": ["index.md", …] }
const META = JSON.parse(fs.readFileSync(path.join(GUIDE, 'tools', 'guide.json'), 'utf8'));
const CHAPTERS = META.chapters;
const fileId = (f) => 'chapter-' + f.replace(/\.md$/, '');
const problems = [];

// Pass 1: anchors declared in each chapter (<a id="..."></a>).
const sources = Object.fromEntries(CHAPTERS.map((f) => [f, fs.readFileSync(path.join(GUIDE, f), 'utf8')]));
const anchors = new Set();
for (const [f, md] of Object.entries(sources)) {
  anchors.add(fileId(f));
  for (const m of md.matchAll(/<a id="([^"]+)"><\/a>/g)) {
    if (anchors.has(m[1])) problems.push(`${f}: duplicate anchor #${m[1]}`);
    anchors.add(m[1]);
  }
}

// Links: "02-requester.md#uc-12" → "#uc-12", "faq.md" → "#chapter-faq". Images: inline base64.
function rewriteHref(href, from) {
  if (/^(https?:|mailto:)/.test(href)) return href;
  const [file, hash] = href.split('#');
  if (file === META.html) return '#chapter-index';
  if (file && file.startsWith('../')) return otherGuideHref(file, hash, href, from);
  if (file && !CHAPTERS.includes(file)) {
    problems.push(`${from}: link to unknown file ${href}`);
    return href;
  }
  const target = hash || fileId(file);
  if (!anchors.has(target)) problems.push(`${from}: link to missing anchor ${href}`);
  return '#' + target;
}
// A chapter of another guide ("../events-user-guide/02-bazaars-review.md#uc-21") → that guide's combined page
// ("../events-user-guide/events-user-guide.html#uc-21"). The chapter must be listed in that guide and declare the anchor.
function otherGuideHref(file, hash, href, from) {
  const dir = path.dirname(file);
  const metaFile = path.join(GUIDE, dir, 'tools', 'guide.json');
  const chapter = path.join(GUIDE, file);
  if (!fs.existsSync(metaFile) || !fs.existsSync(chapter)) {
    problems.push(`${from}: link to unknown file ${href}`);
    return href;
  }
  const other = JSON.parse(fs.readFileSync(metaFile, 'utf8'));
  if (!other.chapters.includes(path.basename(file))) problems.push(`${from}: ${href} is not a chapter of ${dir}`);
  if (hash && !fs.readFileSync(chapter, 'utf8').includes(`<a id="${hash}"></a>`)) problems.push(`${from}: link to missing anchor ${href}`);
  return `${dir}/${other.html}#${hash || fileId(path.basename(file))}`;
}

let imageCount = 0;
let imageBytes = 0;
function inlineImage(src, from) {
  const file = path.join(GUIDE, src);
  if (!fs.existsSync(file)) {
    problems.push(`${from}: missing image ${src}`);
    return src;
  }
  const data = fs.readFileSync(file);
  imageCount++;
  imageBytes += data.length;
  return 'data:image/png;base64,' + data.toString('base64');
}

// Pass 2: Markdown → HTML.
const diagrams = [];
const sections = [];
for (const f of CHAPTERS) {
  const marked = new Marked({
    gfm: true,
    renderer: {
      code({ text, lang }) {
        if (lang === 'mermaid') {
          diagrams.push(text);
          return `<div class="diagram" data-diagram="${diagrams.length - 1}"></div>`;
        }
        return false;
      },
    },
    walkTokens(token) {
      if (token.type === 'link') token.href = rewriteHref(token.href, f);
      if (token.type === 'image') token.href = inlineImage(token.href, f);
    },
  });
  let html = marked.parse(sources[f]);
  // Raw HTML links and images written directly in the Markdown.
  html = html.replace(/<img src="(images\/[^"]+)"/g, (_, src) => `<img src="${inlineImage(src, f)}"`);
  html = html.replace(/href="([^"#:]+\.md(#[^"]*)?|#[^"]+)"/g, (_, href) => `href="${rewriteHref(href, f)}"`);
  sections.push(`<section id="${fileId(f)}">\n${html}\n</section>`);
}

if (problems.length) {
  console.error(problems.join('\n'));
  process.exit(1);
}

// Pass 3: render the Mermaid diagrams to SVG in Chromium (no network: the script is read from node_modules).
const browser = await chromium.launch({ executablePath: process.env.CHROME ?? '/usr/bin/google-chrome' });
const page = await browser.newPage();
await page.setContent('<!doctype html><html dir="rtl"><body></body></html>');
await page.addScriptTag({ path: path.join(path.dirname(new URL(import.meta.url).pathname), 'node_modules/mermaid/dist/mermaid.min.js') });
const svgs = await page.evaluate(async (list) => {
  window.mermaid.initialize({ startOnLoad: false, theme: 'neutral', fontFamily: 'Cairo, "Noto Sans Arabic", sans-serif', securityLevel: 'strict' });
  const out = [];
  for (const [i, text] of list.entries()) {
    const { svg } = await window.mermaid.render(`diagram-${i}`, text);
    out.push(svg);
  }
  return out;
}, diagrams);
await browser.close();

let body = sections.join('\n<hr class="chapter-break">\n');
body = body.replace(/<div class="diagram" data-diagram="(\d+)"><\/div>/g, (_, i) => `<div class="diagram">${svgs[Number(i)]}</div>`);

const css = `
body{font-family:Cairo,"Noto Sans Arabic","Segoe UI",Tahoma,sans-serif;max-width:1100px;margin:0 auto;padding:24px;line-height:1.8;color:#1f2933;background:#fff}
h1,h2,h3,h4{line-height:1.4;color:#102a43}h1{border-bottom:3px solid #e8590c;padding-bottom:6px}h2{border-bottom:1px solid #d9e2ec;padding-bottom:4px;margin-top:2.2em}
img{max-width:100%;height:auto;border:1px solid #d9e2ec;border-radius:6px;margin:6px 0 14px;display:block}
table{border-collapse:collapse;width:100%;margin:10px 0}th,td{border:1px solid #d9e2ec;padding:6px 10px;text-align:right;vertical-align:top}th{background:#f0f4f8}
code{background:#f0f4f8;padding:1px 5px;border-radius:4px;direction:ltr;unicode-bidi:embed}pre{background:#f0f4f8;padding:10px;overflow:auto;direction:ltr;text-align:left}
blockquote{border-right:4px solid #e8590c;margin:10px 0;padding:4px 14px;background:#fff8f3}blockquote p{margin:4px 0}
.diagram{overflow:auto;text-align:center;margin:12px 0}.diagram svg{max-width:100%;height:auto}
hr.chapter-break{border:0;border-top:4px double #bcccdc;margin:48px 0}
@media print{hr.chapter-break{page-break-after:always;border:0}img{page-break-inside:avoid}}
`;
const html = `<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${META.title}</title>
<style>${css}</style>
</head>
<body>
${body}
</body>
</html>
`;
fs.writeFileSync(path.join(GUIDE, META.html), html);
console.log(`${META.html}: ${CHAPTERS.length} chapters, ${imageCount} images (${(imageBytes / 1048576).toFixed(1)} MB), ${diagrams.length} diagrams, ${(Buffer.byteLength(html) / 1048576).toFixed(1)} MB`);
