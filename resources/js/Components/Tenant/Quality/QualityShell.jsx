import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { ClipboardCheck, GraduationCap, ListChecks } from 'lucide-react';

const q = 'tenant.admin.quality.index';

/** Quality's sections are pages of one route, told apart by ?tab=. */
export const QUALITY_SECTIONS = [
    { label: 'Reviews', icon: ClipboardCheck, items: [
        { label: 'Reviews', route: q, pattern: q, tab: 'reviews', defaultTab: true, icon: ClipboardCheck, permission: 'quality.view', description: 'Score conversations and tickets against a scorecard.' },
    ] },
    { label: 'Scorecards', icon: ListChecks, items: [
        { label: 'Scorecards', route: q, pattern: q, tab: 'scorecards', icon: ListChecks, permission: 'quality.view', description: 'The criteria and passing score each review is measured against.' },
    ] },
    { label: 'Coaching', icon: GraduationCap, items: [
        { label: 'Coaching', route: q, pattern: q, tab: 'coaching', icon: GraduationCap, permission: 'quality.view', description: 'Coaching sessions that follow up on reviews.' },
    ] },
];

/** Every Quality page: tabs across the top, no submenu. */
export default function QualityShell(props) {
    return <TabbedWorkspace workspace="Quality" sections={QUALITY_SECTIONS} bare {...props} />;
}
