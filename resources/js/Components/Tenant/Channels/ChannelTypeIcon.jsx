import whatsappSvg from 'simple-icons/icons/whatsapp.svg?raw';
import telegramSvg from 'simple-icons/icons/telegram.svg?raw';
import instagramSvg from 'simple-icons/icons/instagram.svg?raw';
import messengerSvg from 'simple-icons/icons/messenger.svg?raw';
import { Mail, MessageCircle, MessageSquareText } from 'lucide-react';

function pathOf(svg) {
    return svg.match(/<path d="([^"]+)"/)?.[1] ?? '';
}

// Real brand marks where the channel *is* the brand (WhatsApp, Telegram,
// Instagram, Messenger) — matching Connections' IntegrationIcon, which does
// the same for third-party app integrations.
const BRAND_ICONS = {
    whatsapp: { path: pathOf(whatsappSvg), hex: '25D366' },
    telegram: { path: pathOf(telegramSvg), hex: '26A5E4' },
    instagram: { path: pathOf(instagramSvg), hex: 'E4405F' },
    messenger: { path: pathOf(messengerSvg), hex: '00B2FF' },
};

// Email, web chat, and SMS aren't a single brand — a generic, themed icon
// fits better than picking one provider's logo to stand in for all of them.
const GENERIC_ICONS = {
    email: { icon: Mail, hex: '475569' },
    web_chat: { icon: MessageCircle, hex: '4C4BC4' },
    sms: { icon: MessageSquareText, hex: '475569' },
};

const SIZES = {
    sm: { tile: 'h-8 w-8 rounded-lg', icon: 'h-4 w-4', text: 'text-xs' },
    md: { tile: 'h-11 w-11 rounded-xl', icon: 'h-5 w-5', text: 'text-sm' },
    lg: { tile: 'h-14 w-14 rounded-2xl', icon: 'h-6 w-6', text: 'text-base' },
};

export default function ChannelTypeIcon({ type, size = 'md', className = '' }) {
    const brand = BRAND_ICONS[type];
    const generic = GENERIC_ICONS[type];
    const { tile, icon, text } = SIZES[size] || SIZES.md;

    return (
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
                <span className={`font-bold ${text}`} style={{ color: '#475569' }}>?</span>
            )}
        </span>
    );
}
