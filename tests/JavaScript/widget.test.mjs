/**
 * Guards the standalone web-chat widget.
 *
 * `public/promptbot-widget.js` is served directly to third-party pages and is
 * not part of the Vite build, so it carries its own mirror of the Markdown
 * renderer. Two things can go wrong with that arrangement and neither shows up
 * in a normal build: the mirror can drift away from the reference
 * implementation, and someone can "fix" a rendering bug by reaching for
 * `innerHTML` on customer-facing text.
 *
 * These are source-level assertions rather than behavioural ones. Executing
 * the widget would need a full DOM plus a shadow root, and the behaviour of the
 * renderer itself is already covered against the reference implementation in
 * markdown.test.mjs — what is worth checking here is that the copy in the
 * widget still has the same shape and the same safety properties.
 */

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const widget = readFileSync(new URL('../../public/promptbot-widget.js', import.meta.url), 'utf8');
const reference = readFileSync(new URL('../../resources/js/Lib/markdown.js', import.meta.url), 'utf8');

test('the widget parses without syntax errors', () => {
    // `new Function` compiles without executing, which is enough to catch the
    // truncation and brace errors that hand-editing a 900-line IIFE invites.
    assert.doesNotThrow(() => new Function(widget));
});

test('the widget renders bot messages as Markdown rather than plain text', () => {
    assert.ok(widget.includes('renderMarkdownInto(box, message.body)'), 'Bot messages are no longer Markdown-rendered.');
    // The visitor's own message must stay literal — rendering it would show
    // them something other than what they typed.
    assert.ok(/if \(isOutbound\) \{\s*box\.textContent = message\.body;/.test(widget), 'The visitor\'s own message is no longer rendered as plain text.');
});

test('the widget never assigns model output to innerHTML', () => {
    // innerHTML is used in the widget for its own static icon markup, which is
    // a constant in this file. What must never happen is an assignment whose
    // right-hand side involves a message, a body, or rendered content.
    const assignments = widget.match(/\.innerHTML\s*=\s*[^;]+/g) || [];

    for (const assignment of assignments) {
        assert.ok(
            !/message|body|text|source|content|answer/i.test(assignment),
            `innerHTML is assigned from model-influenced data: ${assignment}`,
        );
    }

    assert.ok(!widget.includes('insertAdjacentHTML'), 'insertAdjacentHTML would bypass the safe renderer.');
    assert.ok(!widget.includes('document.write'), 'document.write would bypass the safe renderer.');
});

test('the widget link handling matches the reference implementation', () => {
    for (const property of ['noopener noreferrer nofollow', "'http:', 'https:', 'mailto:', 'tel:'", 'mdSafeHref']) {
        assert.ok(widget.includes(property), `The widget is missing link hardening: ${property}`);
    }

    // The same allowlist, spelled the same way, in both files.
    assert.ok(reference.includes("'http:', 'https:', 'mailto:', 'tel:'"));
    assert.ok(reference.includes('noopener noreferrer nofollow'));
});

test('the widget mirror still implements every stage of the reference renderer', () => {
    // Named differently (module exports vs IIFE locals) but one-to-one. A stage
    // missing here means the mirror has drifted and the two surfaces no longer
    // render a reply the same way.
    const stages = [
        ['toBlocks', 'mdBlocks'],
        ['inlineTokens', 'mdInlineTokens'],
        ['appendInline', 'mdAppendInline'],
        ['safeHref', 'mdSafeHref'],
        ['renderMarkdownInto', 'renderMarkdownInto'],
    ];

    for (const [referenceName, widgetName] of stages) {
        assert.ok(reference.includes(`function ${referenceName}(`), `The reference renderer lost ${referenceName}.`);
        assert.ok(widget.includes(`function ${widgetName}(`), `The widget mirror lost ${widgetName}.`);
    }

    // The inline grammar is the part most likely to drift, and the part where
    // drift is least visible. It must be character-identical.
    const grammar = /var pattern = (\/\(`\[\^`.*?\/g);/.exec(widget);
    const referenceGrammar = /const pattern = (\/\(`\[\^`.*?\/g);/.exec(reference);

    assert.ok(grammar, 'The widget inline grammar could not be located.');
    assert.ok(referenceGrammar, 'The reference inline grammar could not be located.');
    assert.equal(grammar[1], referenceGrammar[1], 'The widget inline Markdown grammar has drifted from the reference implementation.');
});

test('the widget only renders the display-safe source fields', () => {
    // The poll endpoint deliberately exposes `metadata.sources_used` and
    // nothing else. Reading any other metadata key here would mean the server
    // has to start sending internal detail to third-party pages.
    const reads = widget.match(/message\.metadata\.\w+/g) || [];
    const unique = [...new Set(reads)];

    assert.deepEqual(unique, ['message.metadata.sources_used'], `The widget reads unexpected metadata: ${unique.join(', ')}`);
});
