/**
 * Markdown rendering and XSS tests.
 *
 * Run with:  npm run test:js
 *
 * Uses Node's built-in test runner and a minimal DOM stub rather than jsdom —
 * the renderer only ever calls `createElement`, `createTextNode`,
 * `appendChild`, `removeChild`, `setAttribute` and `textContent`, and that is
 * the entire point of the design. A stub that implements exactly those makes
 * the safety property *visible*: if the renderer ever reached for `innerHTML`,
 * these tests would fail with an undefined property rather than quietly
 * rendering markup.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';

/** Minimal DOM stub. `innerHTML` is deliberately absent — see above. */
function element(tag) {
    return {
        tagName: tag.toUpperCase(),
        childNodes: [],
        attributes: {},
        _text: '',
        ownerDocument: doc,
        get firstChild() { return this.childNodes[0] || null; },
        set textContent(value) { this._text = String(value); this.childNodes = []; },
        get textContent() {
            return this.childNodes.length
                ? this.childNodes.map((child) => child.textContent).join('')
                : this._text;
        },
        appendChild(child) { this.childNodes.push(child); return child; },
        removeChild(child) { this.childNodes = this.childNodes.filter((node) => node !== child); return child; },
        setAttribute(name, value) { this.attributes[name] = String(value); },
        getAttribute(name) { return this.attributes[name] ?? null; },
        classList: { add() {} },
    };
}

const doc = {
    createElement: element,
    createTextNode(value) {
        return { tagName: '#text', childNodes: [], textContent: String(value), ownerDocument: doc };
    },
};

globalThis.document = doc;

const { renderMarkdownInto, safeHref } = await import('../../resources/js/Lib/markdown.js');

/** Depth-first search for the first element with the given tag. */
function find(node, tag) {
    if (node.tagName === tag.toUpperCase()) return node;
    for (const child of node.childNodes) {
        const hit = find(child, tag);
        if (hit) return hit;
    }
    return null;
}

function findAll(node, tag, out = []) {
    if (node.tagName === tag.toUpperCase()) out.push(node);
    node.childNodes.forEach((child) => findAll(child, tag, out));
    return out;
}

function render(source) {
    return renderMarkdownInto(element('div'), source);
}

// ---- CASE 8: Markdown renders as formatting, not as literal symbols ------

test('bold, italics and lists render as elements', () => {
    const root = render('**Important**\n\n- Item one\n- Item two');

    const strong = find(root, 'strong');
    assert.ok(strong, 'No <strong> was produced for **Important**.');
    assert.equal(strong.textContent, 'Important');

    const list = find(root, 'ul');
    assert.ok(list, 'No <ul> was produced for a bulleted list.');
    assert.equal(list.childNodes.length, 2);
    assert.equal(list.childNodes[0].textContent, 'Item one');

    // The literal asterisks must be gone — that is the whole bug.
    assert.ok(!root.textContent.includes('**'), 'Raw ** survived into the output.');
});

test('numbered lists, inline code and fenced code render correctly', () => {
    const ordered = render('1. First\n2. Second');
    assert.ok(find(ordered, 'ol'), 'A numbered list did not produce <ol>.');
    assert.equal(find(ordered, 'ol').childNodes.length, 2);

    const inline = render('Call `getUser()` first.');
    assert.equal(find(inline, 'code').textContent, 'getUser()');

    const fenced = render('Here:\n\n```js\nconst a = 1;\n```');
    const pre = find(fenced, 'pre');
    assert.ok(pre, 'A fenced block did not produce <pre>.');
    assert.equal(find(pre, 'code').textContent, 'const a = 1;');
});

test('a heading collapses to an emphasised paragraph rather than an <h1>', () => {
    const root = render('### Pricing');

    assert.equal(find(root, 'h1'), null);
    assert.equal(find(root, 'h3'), null);
    assert.equal(find(root, 'strong').textContent, 'Pricing');
    assert.ok(!root.textContent.includes('#'), 'Raw # survived into the output.');
});

test('markdown inside a fenced block is not interpreted', () => {
    const root = render('```\n**not bold**\n- not a list\n```');

    assert.equal(find(root, 'strong'), null);
    assert.equal(find(root, 'ul'), null);
    assert.ok(find(root, 'pre').textContent.includes('**not bold**'));
});

// ---- CASE 9: hostile input is inert --------------------------------------

test('script tags and event handlers in the source are rendered as text, never as markup', () => {
    const hostile = [
        '<script>alert(1)</script>',
        '<img src=x onerror="alert(1)">',
        '<iframe src="javascript:alert(1)"></iframe>',
        '<svg/onload=alert(1)>',
        '**bold** <script>steal()</script>',
        '</p><script>alert(document.cookie)</script><p>',
    ];

    for (const source of hostile) {
        const root = render(source);

        assert.equal(find(root, 'script'), null, `A <script> element was created from: ${source}`);
        assert.equal(find(root, 'img'), null, `An <img> element was created from: ${source}`);
        assert.equal(find(root, 'iframe'), null, `An <iframe> element was created from: ${source}`);
        assert.equal(find(root, 'svg'), null, `An <svg> element was created from: ${source}`);

        // The markup survives as visible text, which is the safe outcome.
        assert.ok(root.textContent.includes('alert') || root.textContent.includes('steal'));
    }
});

test('dangerous link schemes never become anchors', () => {
    for (const scheme of ['javascript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)', 'file:///etc/passwd']) {
        assert.equal(safeHref(scheme), null, `${scheme} was accepted as a link href.`);

        const root = render(`[click me](${scheme})`);
        assert.equal(find(root, 'a'), null, `${scheme} produced an anchor.`);
        // Degrades to the label as plain text, so nothing silently disappears.
        assert.ok(root.textContent.includes('click me'));
    }

    // Relative URLs are rejected: on a third-party page they point at the
    // customer's own site, which is never what a support answer means.
    assert.equal(safeHref('/admin'), null);
    assert.equal(safeHref(''), null);
    assert.equal(safeHref(null), null);
});

test('safe links open in a new tab with a hardened rel', () => {
    const root = render('See [our pricing](https://example.test/pricing) for details.');
    const anchor = find(root, 'a');

    assert.ok(anchor, 'A https link did not produce an anchor.');
    assert.equal(anchor.getAttribute('href'), 'https://example.test/pricing');
    assert.equal(anchor.getAttribute('target'), '_blank');

    const rel = anchor.getAttribute('rel').split(' ');
    assert.ok(rel.includes('noopener'), 'rel is missing noopener.');
    assert.ok(rel.includes('noreferrer'), 'rel is missing noreferrer.');

    // mailto is allowed; bare URLs are autolinked.
    assert.ok(find(render('[mail us](mailto:help@example.test)'), 'a'));
    assert.equal(find(render('Visit https://example.test today'), 'a').getAttribute('href'), 'https://example.test/');
});

test('a link label containing markup stays text', () => {
    const root = render('[<script>alert(1)</script>](https://example.test)');
    const anchor = find(root, 'a');

    assert.ok(anchor);
    assert.equal(find(anchor, 'script'), null);
    assert.ok(anchor.textContent.includes('alert(1)'));
});

test('rendering twice replaces the previous content rather than appending', () => {
    const host = element('div');

    renderMarkdownInto(host, 'First');
    renderMarkdownInto(host, 'Second');

    assert.equal(host.childNodes.length, 1);
    assert.equal(host.textContent, 'Second');
});

test('empty and null input render nothing without throwing', () => {
    assert.equal(render('').childNodes.length, 0);
    assert.equal(render(null).childNodes.length, 0);
    assert.equal(render(undefined).childNodes.length, 0);
});

test('paragraphs and soft line breaks are preserved', () => {
    const root = render('Line one\nLine two\n\nSecond paragraph');

    assert.equal(findAll(root, 'p').length, 2);
    assert.equal(findAll(root, 'br').length, 1);
});
