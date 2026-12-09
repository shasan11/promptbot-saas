import { fireEvent, render, screen, within } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Input from './Input';

const hourLabel = (h) => new Date(2000, 0, 1, h).toLocaleTimeString(undefined, { hour: 'numeric' });

async function open(name) {
    fireEvent.click(screen.getByRole('button', { name }));
    return {
        hours: within(await screen.findByRole('group', { name: 'Hour' })),
        minutes: within(screen.getByRole('group', { name: 'Minute' })),
    };
}

describe('TimePicker (via Input type="time")', () => {
    it('replaces the native time input with a styled trigger', () => {
        render(<Input type="time" value="14:30" onChange={() => {}} aria-label="Opens" />);
        expect(document.querySelector('input[type="time"]')).toBeNull();
        expect(screen.getByRole('button', { name: 'Opens' })).toHaveTextContent('30');
    });

    it('emits HH:mm, keeping the minute when the hour changes', async () => {
        const onChange = vi.fn();
        render(<Input type="time" value="14:30" onChange={onChange} aria-label="Opens" />);
        const { hours } = await open('Opens');
        fireEvent.click(hours.getByRole('button', { name: hourLabel(8) }));
        expect(onChange.mock.calls[0][0].target.value).toBe('08:30');
    });

    it('shows an off-step minute as selected', async () => {
        render(<Input type="time" value="09:07" onChange={() => {}} aria-label="Opens" />);
        const { minutes } = await open('Opens');
        expect(minutes.getByRole('button', { name: '07' })).toHaveAttribute('aria-pressed', 'true');
    });

    it('honours the native step attribute in seconds', async () => {
        render(<Input type="time" value="09:00" step="900" onChange={() => {}} aria-label="Opens" />);
        const { minutes } = await open('Opens');
        expect(minutes.getAllByRole('button').map((b) => b.textContent)).toEqual(['00', '15', '30', '45']);
    });

    it('uses the same columns for the time part of datetime-local', async () => {
        const onChange = vi.fn();
        render(<Input type="datetime-local" value="2026-03-14T16:45" onChange={onChange} aria-label="When" />);
        const { minutes } = await open('When');
        expect(document.querySelector('input[type="time"]')).toBeNull();
        fireEvent.click(minutes.getByRole('button', { name: '15' }));
        expect(onChange.mock.calls[0][0].target.value).toBe('2026-03-14T16:15');
    });
});
