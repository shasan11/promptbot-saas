import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Input from './Input';

describe('DatePicker (via Input type="date")', () => {
    it('replaces the native date input with a styled trigger showing the value', () => {
        render(<Input type="date" value="2026-03-14" onChange={() => {}} aria-label="Due" />);
        expect(document.querySelector('input[type="date"]')).toBeNull();
        expect(screen.getByRole('button', { name: 'Due' })).toHaveTextContent('2026');
    });

    it('emits a native-shaped change event with a YYYY-MM-DD value', async () => {
        const onChange = vi.fn();
        render(<Input type="date" value="2026-03-14" onChange={onChange} aria-label="Due" />);
        fireEvent.click(screen.getByRole('button', { name: 'Due' }));
        const day = await screen.findByRole('button', {
            name: new Date(2026, 2, 20).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
        });
        fireEvent.click(day);
        expect(onChange).toHaveBeenCalledWith(expect.objectContaining({ target: expect.objectContaining({ value: '2026-03-20' }) }));
    });

    it('keeps the time when a new day is picked for datetime-local', async () => {
        const onChange = vi.fn();
        render(<Input type="datetime-local" value="2026-03-14T16:45" onChange={onChange} aria-label="When" />);
        fireEvent.click(screen.getByRole('button', { name: 'When' }));
        const day = await screen.findByRole('button', {
            name: new Date(2026, 2, 2).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
        });
        fireEvent.click(day);
        expect(onChange.mock.calls[0][0].target.value).toBe('2026-03-02T16:45');
    });

    it('submits the value with native forms when given a name', () => {
        render(
            <form data-testid="form">
                <Input type="date" name="from" defaultValue="2026-01-05" aria-label="From" />
            </form>,
        );
        const data = Object.fromEntries(new globalThis.FormData(screen.getByTestId('form')));
        expect(data.from).toBe('2026-01-05');
    });

    it('disables days outside min / max', async () => {
        render(<Input type="date" value="2026-03-14" min="2026-03-10" onChange={() => {}} aria-label="Due" />);
        fireEvent.click(screen.getByRole('button', { name: 'Due' }));
        const early = await screen.findByRole('button', {
            name: new Date(2026, 2, 9).toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' }),
        });
        expect(early).toBeDisabled();
    });
});
