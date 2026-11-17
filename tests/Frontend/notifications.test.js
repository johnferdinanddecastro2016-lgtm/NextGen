import { afterEach, expect, it, vi } from 'vitest';

afterEach(() => {
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

it('submits a delivery action with session CSRF and shows API errors without claiming success', async () => {
    vi.resetModules();
    window.history.replaceState({}, '', '/notifications');
    document.body.innerHTML = '<main><p data-notification-feedback hidden></p><form method="POST" action="/api/v1/notifications/1/retry" data-notification-action><input name="_token" value="test-csrf"><button type="submit">Retry notification</button></form></main>';
    const fetch = vi.fn().mockResolvedValue({ ok: false, json: async () => ({ errors: { status: ['Only failed or unconfigured notifications may be retried.'] } }) });
    vi.stubGlobal('fetch', fetch);
    await import('../../resources/js/app.js');
    const form = document.querySelector('form');
    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

    await vi.waitFor(() => expect(document.querySelector('[data-notification-feedback]').hidden).toBe(false));

    expect(fetch).toHaveBeenCalledWith(expect.stringContaining('/api/v1/notifications/1/retry'), expect.objectContaining({ method: 'POST', credentials: 'same-origin' }));
    expect(fetch.mock.calls[0][1].body.get('_token')).toBe('test-csrf');
    expect(document.querySelector('[data-notification-feedback]').textContent).toContain('Only failed or unconfigured');
    expect(form.dataset.submitting).toBeUndefined();
    expect(form.querySelector('button').classList.contains('is-submitting')).toBe(false);
});
