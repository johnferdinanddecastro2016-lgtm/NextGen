import { afterEach, beforeEach, expect, it, vi } from 'vitest';

beforeEach(() => {
    vi.resetModules();
    vi.useFakeTimers();
    vi.spyOn(document, 'hidden', 'get').mockReturnValue(false);
    document.body.innerHTML = '<span data-payment-unread-badge data-count-url="/payments/unread-count" hidden>0</span>';
});

afterEach(() => {
    window.dispatchEvent(new Event('pagehide'));
    vi.useRealTimers();
    vi.restoreAllMocks();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

it('polls without marking payments read and hides the badge once another tab has viewed payments', async () => {
    const fetch = vi.fn()
        .mockResolvedValueOnce({ ok: true, json: async () => ({ count: 3 }) })
        .mockResolvedValueOnce({ ok: true, json: async () => ({ count: 0 }) });
    vi.stubGlobal('fetch', fetch);
    await import('../../resources/js/app.js');

    await vi.advanceTimersByTimeAsync(15000);

    const badge = document.querySelector('[data-payment-unread-badge]');
    expect(badge.hidden).toBe(false);
    expect(badge.textContent).toBe('3');
    expect(badge.getAttribute('aria-label')).toBe('3 new payments');
    expect(fetch).toHaveBeenCalledWith('/payments/unread-count', expect.objectContaining({ credentials: 'same-origin', cache: 'no-store' }));

    await vi.advanceTimersByTimeAsync(15000);

    expect(badge.hidden).toBe(true);
    expect(badge.textContent).toBe('0');
});

it('keeps the last count on network failure and stops polling when leaving the page', async () => {
    const badge = document.querySelector('[data-payment-unread-badge]');
    badge.textContent = '2';
    badge.hidden = false;
    const fetch = vi.fn().mockRejectedValue(new Error('Offline'));
    vi.stubGlobal('fetch', fetch);
    await import('../../resources/js/app.js');

    await vi.advanceTimersByTimeAsync(15000);

    expect(badge.hidden).toBe(false);
    expect(badge.textContent).toBe('2');
    window.dispatchEvent(new Event('pagehide'));
    await vi.advanceTimersByTimeAsync(30000);
    expect(fetch).toHaveBeenCalledTimes(1);
});
