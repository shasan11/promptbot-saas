/**
 * Safe Markdown rendering for AI-generated text.
 *
 * ## Why this exists rather than `marked` + `DOMPurify`
 *
 * Both surfaces that show model output need the same renderer: the React
 * admin app (bundled by Vite) and `public/promptbot-widget.js`, which is a
 * hand-maintained standalone IIFE served directly to third-party sites and is
 * deliberately not part of the build. A library-based renderer could be
 * bundled into one and not the other, so the two would drift — and pulling a
 * parser from a CDN inside a customer's page is exactly the fragile external
 * dependency to avoid.
 *
 * ## Why it is XSS-safe
 *
 * The output is never assembled as an HTML string. Every text node is written
 * with `textContent` and every element is created with `document.createElement`
 * from a fixed set of tag names. There is no code path that hands attacker-
 * influenced markup to `innerHTML`, so there is nothing for a sanitizer to
 * sanitize — script tags, event-handler attributes and `<img onerror>` in the
 * source text are inert because they are only ever *text*.
 *
 * The one attribute that carries model-influenced data is a link's `href`, and
 * it is scheme-checked (`safeHref`) before being set: `javascript:`, `data:`
 * and `vbscript:` URLs are dropped and the link degrades to plain text.
 *
 * ## Scope
 *
 * A pragmatic subset — paragraphs, line breaks, bold, italic, inline code,
 * fenced code, links, and bulleted/numbered lists. Headings are rendered as
 * bold paragraphs rather than `<h1>`–`<h6>`: a chat bubble is not a document,
 * and a model emitting `### Pricing` should read as emphasis, not blow up the
 * type scale. Tables, images, blockquotes and HTML passthrough are not
 * supported and render as literal text, which is the safe direction.
 */

const SAFE_SCHEMES = ['http:', 'https:', 'mailto:', 'tel:'];

/**
 * Returns the href to use, or null when the URL must not become a link.
 *
 * Anything that does not parse, or that parses to a scheme outside the
 * allowlist, is rejected. Relative URLs are rejected too: the widget runs on
 * a third-party page where a relative link points at *their* site, which is
 * never what a support answer means.
 */
export function safeHref(raw) {
    if (typeof raw !== 'string') return null;

    const trimmed = raw.trim();
    if (!trimmed) return null;

    try {
        const url = new URL(trimmed);
        return SAFE_SCHEMES.indexOf(url.protocol) !== -1 ? url.href : null;
    } catch (error) {
        return null;
    }
}

/**
 * Splits the source into block-level chunks.
 *
 * Fenced code is consumed first and verbatim so that Markdown syntax inside a
 * code block — which is content, not formatting — is never interpreted.
 */
function toBlocks(source) {
    const lines = String(source).replace(/\r\n?/g, '\n').split('\n');
    const blocks = [];
    let index = 0;

    while (index < lines.length) {
        const line = lines[index];
        const fence = /^\s*(```|~~~)(.*)$/.exec(line);

        if (fence) {
            const marker = fence[1];
            const code = [];
            index++;

            while (index < lines.length && !new RegExp('^\\s*' + marker + '\\s*$').test(lines[index])) {
                code.push(lines[index]);
                index++;
            }

            // An unterminated fence still renders as code. The alternative —
            // treating it as prose — turns a truncated reply into a wall of
            // unformatted symbols.
            index++;
            blocks.push({ type: 'code', language: fence[2].trim(), text: code.join('\n') });
            continue;
        }

        if (!line.trim()) {
            index++;
            continue;
        }

        const bullet = /^\s*[-*+]\s+(.*)$/.exec(line);
        const numbered = /^\s*\d{1,3}[.)]\s+(.*)$/.exec(line);

        if (bullet || numbered) {
            const ordered = Boolean(numbered);
            const items = [];

            while (index < lines.length) {
                const current = lines[index];
                const match = ordered
                    ? /^\s*\d{1,3}[.)]\s+(.*)$/.exec(current)
                    : /^\s*[-*+]\s+(.*)$/.exec(current);

                if (!match) break;

                items.push(match[1]);
                index++;
            }

            blocks.push({ type: 'list', ordered, items });
            continue;
        }

        // A paragraph runs until a blank line or the start of another block.
        const paragraph = [];

        while (index < lines.length) {
            const current = lines[index];
            if (!current.trim()) break;
            if (/^\s*(```|~~~)/.test(current)) break;
            if (/^\s*[-*+]\s+/.test(current)) break;
            if (/^\s*\d{1,3}[.)]\s+/.test(current)) break;

            paragraph.push(current);
            index++;
        }

        blocks.push({ type: 'paragraph', text: paragraph.join('\n') });
    }

    return blocks;
}

/**
 * Tokenises one line of inline Markdown.
 *
 * Inline code is matched before emphasis so that `**` inside backticks stays
 * literal. Links are matched before emphasis for the same reason — a link
 * label may legitimately contain underscores.
 */
function inlineTokens(text) {
    const pattern = /(`[^`\n]+`)|(\[([^\]\n]+)\]\(([^)\s]+)\))|(\*\*[^*\n]+\*\*)|(__[^_\n]+__)|(\*[^*\n]+\*)|(_[^_\n]+_)|(<?(https?:\/\/[^\s<>()]+)>?)/g;
    const tokens = [];
    let cursor = 0;
    let match;

    while ((match = pattern.exec(text)) !== null) {
        if (match.index > cursor) {
            tokens.push({ type: 'text', value: text.slice(cursor, match.index) });
        }

        if (match[1]) {
            tokens.push({ type: 'code', value: match[1].slice(1, -1) });
        } else if (match[2]) {
            tokens.push({ type: 'link', value: match[3], href: match[4] });
        } else if (match[5]) {
            tokens.push({ type: 'strong', value: match[5].slice(2, -2) });
        } else if (match[6]) {
            tokens.push({ type: 'strong', value: match[6].slice(2, -2) });
        } else if (match[7]) {
            tokens.push({ type: 'em', value: match[7].slice(1, -1) });
        } else if (match[8]) {
            tokens.push({ type: 'em', value: match[8].slice(1, -1) });
        } else if (match[9]) {
            // A bare URL. Autolinked because models write them unbracketed
            // constantly, and an unclickable support link is a dead end.
            tokens.push({ type: 'link', value: match[9], href: match[9] });
        }

        cursor = pattern.lastIndex;
    }

    if (cursor < text.length) {
        tokens.push({ type: 'text', value: text.slice(cursor) });
    }

    return tokens;
}

/** Appends inline content to a parent element, one safe node at a time. */
function appendInline(doc, parent, text) {
    // Soft line breaks inside a paragraph become <br>, matching how the text
    // was written. Models use them for addresses and short enumerations.
    const lines = String(text).split('\n');

    lines.forEach(function (line, lineIndex) {
        if (lineIndex > 0) parent.appendChild(doc.createElement('br'));

        inlineTokens(line).forEach(function (token) {
            if (token.type === 'text') {
                parent.appendChild(doc.createTextNode(token.value));
                return;
            }

            if (token.type === 'link') {
                const href = safeHref(token.href);

                // A rejected scheme degrades to the label as plain text
                // rather than silently vanishing, so the customer still sees
                // what was written.
                if (!href) {
                    parent.appendChild(doc.createTextNode(token.value));
                    return;
                }

                const anchor = doc.createElement('a');
                anchor.setAttribute('href', href);
                anchor.setAttribute('target', '_blank');
                // noopener blocks the opened page from reaching back through
                // window.opener; noreferrer additionally withholds the
                // referrer, which on the widget is a customer's own page URL.
                anchor.setAttribute('rel', 'noopener noreferrer nofollow');
                anchor.textContent = token.value;
                parent.appendChild(anchor);
                return;
            }

            const tag = token.type === 'strong' ? 'strong' : token.type === 'em' ? 'em' : 'code';
            const node = doc.createElement(tag);
            node.textContent = token.value;
            parent.appendChild(node);
        });
    });
}

/**
 * Renders Markdown into an existing element, replacing its contents.
 *
 * Takes the target element rather than returning a string precisely so that
 * no caller can be tempted to assign the result to `innerHTML`.
 */
/** Renders one line of inline tokens back to plain text — markers dropped, content kept. */
function inlineToPlainText(text) {
    return inlineTokens(text).map(function (token) {
        // Every token type — text, link, strong, em, code — carries its
        // visible content in `.value`; only the wrapping syntax (`**`, `[]()`,
        // backticks) is discarded, which is exactly what "plain text" means
        // here. A link's URL is dropped too: a textarea can't make it
        // clickable, so keeping it would just be clutter next to the label.
        return token.value;
    }).join('');
}

/**
 * Reduces Markdown source to clean plain text, for the one context that
 * can't render Markdown at all: a plain `<textarea>`. A model's draft reply
 * still uses `**emphasis**` and bullet lists when it lands in the compose
 * box, and nothing there can turn `**` into bold — it would just be sent to
 * the customer as literal asterisks. This reuses the exact block and inline
 * tokenisers `renderMarkdownInto` uses, so plain-text extraction can never
 * disagree with what the rendered preview actually showed.
 */
export function toPlainText(source) {
    return toBlocks(source == null ? '' : source).map(function (block) {
        if (block.type === 'code') return block.text;

        if (block.type === 'list') {
            return block.items.map(function (item, index) {
                const prefix = block.ordered ? (index + 1) + '. ' : '- ';
                return prefix + inlineToPlainText(item);
            }).join('\n');
        }

        const heading = /^\s*#{1,6}\s+(.*)$/.exec(block.text);
        if (heading && block.text.indexOf('\n') === -1) {
            return inlineToPlainText(heading[1]);
        }

        return block.text.split('\n').map(inlineToPlainText).join('\n');
    }).join('\n\n');
}

export function renderMarkdownInto(element, source) {
    if (!element) return element;

    const doc = element.ownerDocument || document;

    while (element.firstChild) element.removeChild(element.firstChild);

    toBlocks(source == null ? '' : source).forEach(function (block) {
        if (block.type === 'code') {
            const pre = doc.createElement('pre');
            const code = doc.createElement('code');
            // textContent, so a code block containing "</script>" is shown,
            // not executed.
            code.textContent = block.text;
            pre.appendChild(code);
            element.appendChild(pre);
            return;
        }

        if (block.type === 'list') {
            const list = doc.createElement(block.ordered ? 'ol' : 'ul');

            block.items.forEach(function (item) {
                const li = doc.createElement('li');
                appendInline(doc, li, item);
                list.appendChild(li);
            });

            element.appendChild(list);
            return;
        }

        // Headings collapse to an emphasised paragraph — see the file header.
        const heading = /^\s*#{1,6}\s+(.*)$/.exec(block.text);
        const paragraph = doc.createElement('p');

        if (heading && block.text.indexOf('\n') === -1) {
            const strong = doc.createElement('strong');
            appendInline(doc, strong, heading[1]);
            paragraph.appendChild(strong);
        } else {
            appendInline(doc, paragraph, block.text);
        }

        element.appendChild(paragraph);
    });

    return element;
}

export default renderMarkdownInto;
