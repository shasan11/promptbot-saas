import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import Button from './Button';

describe('Button', () => {
    it('renders a native button by default', () => {
        render(<Button>Save</Button>);
        expect(screen.getByRole('button', { name: 'Save' })).toBeInTheDocument();
    });

    it('drops the href when disabled, instead of relying on aria-disabled alone', () => {
        // A disabled Inertia Link is still a fully clickable anchor if the
        // href stays in place — aria-disabled is advisory only. Dropping the
        // href is what actually stops navigation during an in-flight submit.
        render(
            <Button href="/dangerous-action" disabled>
                Delete
            </Button>,
        );

        const element = screen.getByText('Delete').closest('[role="link"]');
        expect(element).toHaveAttribute('aria-disabled', 'true');
        expect(element.tagName).not.toBe('A');
    });

    it('renders as a real link when not disabled', () => {
        render(<Button href="/somewhere">Go</Button>);
        expect(screen.getByRole('link', { name: 'Go' })).toHaveAttribute('href', '/somewhere');
    });
});
