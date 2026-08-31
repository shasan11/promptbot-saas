/**
 * Turns a backend enum/key string into UI-ready text: proper capitalization,
 * underscores replaced with spaces, and acronyms (IMAP, SMTP, SMS, HTML,
 * CC, BCC) kept as acronyms rather than CSS `capitalize`'d into "Imap"/"Cc".
 *
 * Known values get a specific, worded label (e.g. "webhook" -> "Signed
 * inbound webhook", matching what the channel form itself calls it);
 * anything unrecognized falls back to title-casing each word, which is
 * always at least readable even for a value this list hasn't seen yet.
 */
const KNOWN_LABELS = {
    // Channel types (mirrors ChannelManager::catalog()'s labels).
    email: 'Email',
    web_chat: 'Web Chat',
    whatsapp: 'WhatsApp',
    sms: 'SMS',
    messenger: 'Messenger',
    instagram: 'Instagram',
    telegram: 'Telegram',
    voice: 'Voice',

    // Email incoming/outgoing providers.
    webhook: 'Signed inbound webhook',
    imap: 'IMAP',
    laravel_mail: 'Application mail configuration',
    smtp: 'Channel-specific SMTP',

    // Channel capabilities, across every adapter.
    inbound_webhook: 'Inbound webhook',
    inbound_imap: 'Inbound IMAP',
    outbound_email: 'Outbound email',
    outbound_text: 'Outbound text',
    html: 'HTML',
    cc: 'CC',
    bcc: 'BCC',
    attachments: 'Attachments',
    threading_headers: 'Threading headers',
    media: 'Media',
    templates: 'Templates',
    visitor_sessions: 'Visitor sessions',
    realtime_polling: 'Real-time polling',
    pre_chat_form: 'Pre-chat form',
    business_hours: 'Business hours',
};

export function humanize(value) {
    if (!value) return '';

    const key = String(value).toLowerCase();

    if (KNOWN_LABELS[key]) return KNOWN_LABELS[key];

    return key.replaceAll('_', ' ').replace(/\b\w/g, (character) => character.toUpperCase());
}
