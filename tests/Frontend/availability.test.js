import { afterEach, expect, it, vi } from 'vitest';

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

it('refreshes public availability from the current filtered URL after two seconds', async () => {
    vi.useFakeTimers();
    vi.resetModules();
    vi.spyOn(document, 'hidden', 'get').mockReturnValue(false);
    window.history.replaceState({}, '', '/resort?check_in=2026-12-01&check_out=2026-12-03');
    document.body.innerHTML = '<main><div data-availability-list>Previously available</div></main>';
    const fetch = vi.fn().mockResolvedValue({ ok: true, redirected: false, text: async () => '<main><div data-availability-list>No spaces available</div></main>' });
    vi.stubGlobal('fetch', fetch);

    await import('../../resources/js/app.js');
    await vi.advanceTimersByTimeAsync(2000);

    expect(fetch).toHaveBeenCalledWith(expect.stringContaining('/resort?check_in=2026-12-01&check_out=2026-12-03'), expect.objectContaining({ credentials: 'same-origin', cache: 'no-store' }));
    expect(document.querySelector('[data-availability-list]').textContent).toBe('No spaces available');
});
