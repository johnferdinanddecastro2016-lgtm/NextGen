import { describe, it, expect, vi, afterEach } from 'vitest';
import { money, dateOnly, quote, allowedPages, request } from '../../resources/js/resort-api';

afterEach(() => vi.unstubAllGlobals());

describe('Guest pricing and presentation', () => {
    it('quotes multiple nights in Philippine pesos', () => expect(quote(1250.50, '2026-12-01', '2026-12-03')).toBe(2501));
    it('charges one day for a same-day facility visit', () => expect(quote(1000, '2026-12-01', '2026-12-01')).toBe(1000));
    it('does not quote reversed dates', () => expect(quote(1000, '2026-12-03', '2026-12-01')).toBeNull());
    it('does not quote missing dates', () => expect(quote(1000, '', '')).toBeNull());
    it('formats PHP currency with two decimal places', () => expect(money(1250.5)).toContain('1,250.50'));
    it('displays only the calendar date', () => expect(dateOnly('2026-12-01T00:00:00.000Z')).toBe('2026-12-01'));
});

describe('Navigation permissions', () => {
    it('shows owner administration', () => expect(allowedPages('owner')).toEqual(expect.arrayContaining(['users', 'settings', 'activity', 'reports'])));
    it('shows manager account administration but hides owner settings', () => {
        expect(allowedPages('manager')).toContain('reports');
        expect(allowedPages('manager')).toContain('users');
        expect(allowedPages('manager')).not.toContain('settings');
    });
    it('hides financial reports from staff', () => expect(allowedPages('staff')).not.toContain('reports'));
    it('offers no management navigation to customers', () => expect(allowedPages('user')).toEqual([]));
});

describe('Session protected API client', () => {
    it('sends CSRF token, session cookies and JSON to mutation endpoints', async () => {
        const fetch = vi.fn().mockResolvedValue({ ok: true, json: async () => ({ id: 1 }) });
        vi.stubGlobal('fetch', fetch);
        await expect(request('bookings', { method: 'POST', csrf: 'csrf-secret', body: { guests: 2 } })).resolves.toEqual({ id: 1 });
        expect(fetch).toHaveBeenCalledWith('/api/v1/bookings', expect.objectContaining({ credentials: 'same-origin', method: 'POST', headers: expect.objectContaining({ 'X-CSRF-TOKEN': 'csrf-secret' }), body: '{"guests":2}' }));
    });
    it('shows validation messages returned by the backend', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 422, json: async () => ({ errors: { guests: ['Guest count exceeds capacity.'] } }) }));
        await expect(request('reservations')).rejects.toThrow('Guest count exceeds capacity.');
    });
    it('retains unauthorized status for login recovery', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: false, status: 401, json: async () => ({ message: 'Unauthenticated.' }) }));
        await expect(request('dashboard')).rejects.toMatchObject({ status: 401 });
    });
});
