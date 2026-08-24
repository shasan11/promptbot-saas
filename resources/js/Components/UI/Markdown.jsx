import { useEffect, useRef } from 'react';
import renderMarkdownInto from '@/Lib/markdown';

/**
 * Renders AI-generated Markdown safely.
 *
 * Deliberately renders through a ref into the DOM rather than returning JSX.
 * The parser in `@/Lib/markdown` builds nodes with `createElement` and
 * `textContent` and is shared verbatim with `public/promptbot-widget.js`, so
 * the admin surfaces and the customer widget cannot drift in either what they
 * render or how they escape it. Reimplementing the same grammar as JSX here
 * would create exactly the second, subtly-different renderer that this is
 * meant to avoid.
 *
 * `dangerouslySetInnerHTML` is never used, and there is no code path that
 * turns model output into an HTML string.
 *
 * @param {string} text      Markdown source.
 * @param {string} className Extra classes; `pb-prose` supplies the typography.
 */
export default function Markdown({ text, className = '' }) {
    const host = useRef(null);

    useEffect(() => {
        renderMarkdownInto(host.current, text || '');
    }, [text]);

    return <div ref={host} className={`pb-prose ${className}`.trim()} />;
}
