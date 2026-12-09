import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { AI_OVERVIEW, AI_SECTIONS } from '@/Components/AI/aiNavigation';

/**
 * Every AI replies page: tabs across the top (Overview, Agents & prompts,
 * Testing, Approvals, Monitoring, Setup), the pages of the current tab as a
 * second row, no side rail and no submenu.
 */
export default function AIShell(props) {
    return <TabbedWorkspace workspace="AI replies" overview={AI_OVERVIEW} sections={AI_SECTIONS} bare {...props} />;
}
