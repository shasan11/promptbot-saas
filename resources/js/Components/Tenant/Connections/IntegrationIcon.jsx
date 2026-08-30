import githubSvg from 'simple-icons/icons/github.svg?raw';
import googledriveSvg from 'simple-icons/icons/googledrive.svg?raw';
import hubspotSvg from 'simple-icons/icons/hubspot.svg?raw';
import notionSvg from 'simple-icons/icons/notion.svg?raw';
import postgresqlSvg from 'simple-icons/icons/postgresql.svg?raw';
import { Code2, Hash, ServerCog } from 'lucide-react';

function pathOf(svg) {
    return svg.match(/<path d="([^"]+)"/)?.[1] ?? '';
}

// Keyed by ConnectionIntegration.key. These are the real brand mark.
const BRAND_ICONS = {
    'google-drive': { path: pathOf(googledriveSvg), hex: '4285F4' },
    hubspot: { path: pathOf(hubspotSvg), hex: 'FF7A59' },
    postgresql: { path: pathOf(postgresqlSvg), hex: '4169E1' },
    github: { path: pathOf(githubSvg), hex: '181717' },
    notion: { path: pathOf(notionSvg), hex: '000000' },
};

// Integrations with no reliable brand-mark source (Slack was pulled from
// simple-icons over trademark policy; "MCP server" and "Custom REST" aren't
// real brands to begin with) get a themed generic icon instead of the exact
// logo — a hash for Slack's channel-based identity, a server for MCP, code
// braces for a custom API.
const GENERIC_ICONS = {
    slack: { icon: Hash, hex: '4A154B' },
    'mcp-server': { icon: ServerCog, hex: '0F172A' },
    'custom-rest': { icon: Code2, hex: '0F172A' },
};

const SIZES = {
    sm: { tile: 'h-8 w-8 rounded-md', icon: 'h-4 w-4', text: 'text-xs' },
    md: { tile: 'h-10 w-10 rounded-md', icon: 'h-5 w-5', text: 'text-sm' },
    lg: { tile: 'h-11 w-11 rounded-xl', icon: 'h-5 w-5', text: 'text-sm' },
};

/**
 * A connection's app icon: the real brand mark when we have one, a themed
 * generic icon when we don't, and the integration's initial letter only as
 * the last resort for anything unrecognized (e.g. a future integration).
 */
export default function IntegrationIcon({ integrationKey, name, size = 'md', className = '' }) {
    const brand = BRAND_ICONS[integrationKey];
    const generic = GENERIC_ICONS[integrationKey];
    const { tile, icon, text } = SIZES[size] || SIZES.md;

    return (
        // A fixed white background, not the `bg-white` utility: this app's dark-theme
        // CSS globally remaps `bg-white` to a dark surface color, which would leave a
        // dark brand mark (GitHub, Notion, MCP, Custom REST) with no contrast against
        // its own tile. A logo badge stays legible against its own logo regardless of
        // app theme, the same way it would on any other product's integration list.
        <span
            className={`flex shrink-0 items-center justify-center border border-slate-200 shadow-sm ${tile} ${className}`}
            style={{ backgroundColor: '#ffffff' }}
        >
            {brand ? (
                <svg viewBox="0 0 24 24" className={icon} fill={`#${brand.hex}`} role="img" aria-hidden="true">
                    <path d={brand.path} />
                </svg>
            ) : generic ? (
                <generic.icon className={icon} style={{ color: `#${generic.hex}` }} strokeWidth={2} aria-hidden="true" />
            ) : (
                <span className={`font-bold ${text}`} style={{ color: '#475569' }}>{(name || '?').charAt(0).toUpperCase()}</span>
            )}
        </span>
    );
}
