import TabbedWorkspace from '@/Components/Tenant/TabbedWorkspace';
import { KNOWLEDGE_OVERVIEW, KNOWLEDGE_SECTIONS } from '@/Components/Knowledge/knowledgeNavigation';

/**
 * Every Knowledge page: tabs across the top (Overview, Knowledge bases,
 * Content, Test knowledge, Insights, Settings), the pages of the current tab
 * as a second row, no side rail and no submenu.
 */
export default function KnowledgeShell(props) {
    return <TabbedWorkspace workspace="Knowledge" overview={KNOWLEDGE_OVERVIEW} sections={KNOWLEDGE_SECTIONS} bare {...props} />;
}
