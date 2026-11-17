import { afterEach, beforeEach, expect, it, vi } from 'vitest';

const gallery = (count = 6) => `<div data-resource-carousel="qa-room">${Array.from({ length: count }, (_, index) => `<img data-carousel-slide alt="Photo ${index + 1}" ${index ? 'hidden' : ''}>`).join('')}<button data-carousel-previous>Previous</button><button data-carousel-next>Next</button><button data-carousel-toggle>Pause</button><span data-carousel-count></span>${Array.from({ length: count }, (_, index) => `<button data-carousel-go="${index}">Photo ${index + 1}</button>`).join('')}</div>`;
const visiblePhoto = () => document.querySelector('[data-carousel-slide]:not([hidden])')?.alt;

beforeEach(() => {
    vi.useFakeTimers();
    vi.resetModules();
    vi.mocked(window.matchMedia).mockReturnValue({ matches: false });
    vi.spyOn(document, 'hidden', 'get').mockReturnValue(false);
    document.body.innerHTML = gallery();
});
afterEach(() => {
    window.dispatchEvent(new Event('pagehide'));
    vi.clearAllTimers();
    vi.useRealTimers();
    vi.unstubAllGlobals();
    document.body.innerHTML = '';
});

it('changes the photo after exactly two seconds and includes more than four photos', async () => {
    await import('../../resources/js/app.js');
    expect(visiblePhoto()).toBe('Photo 1');
    await vi.advanceTimersByTimeAsync(1999);
    expect(visiblePhoto()).toBe('Photo 1');
    await vi.advanceTimersByTimeAsync(1);
    expect(visiblePhoto()).toBe('Photo 2');
    await vi.advanceTimersByTimeAsync(8000);
    expect(visiblePhoto()).toBe('Photo 6');
    await vi.advanceTimersByTimeAsync(2000);
    expect(visiblePhoto()).toBe('Photo 1');
});

it('previous next and photo indicators select the correct picture', async () => {
    await import('../../resources/js/app.js');
    document.querySelector('[data-carousel-previous]').click();
    expect(visiblePhoto()).toBe('Photo 6');
    document.querySelector('[data-carousel-next]').click();
    expect(visiblePhoto()).toBe('Photo 1');
    document.querySelector('[data-carousel-go="4"]').click();
    expect(visiblePhoto()).toBe('Photo 5');
    expect(document.querySelector('[data-carousel-count]').textContent).toBe('5 / 6');
});

it('pause stops automatic movement and play resumes it', async () => {
    await import('../../resources/js/app.js');
    const toggle = document.querySelector('[data-carousel-toggle]');
    toggle.click();
    await vi.advanceTimersByTimeAsync(6000);
    expect(visiblePhoto()).toBe('Photo 1');
    expect(toggle.getAttribute('aria-pressed')).toBe('true');
    toggle.click();
    await vi.advanceTimersByTimeAsync(2000);
    expect(visiblePhoto()).toBe('Photo 2');
});

it('hidden browser tabs do not advance photos', async () => {
    vi.spyOn(document, 'hidden', 'get').mockReturnValue(true);
    await import('../../resources/js/app.js');
    await vi.advanceTimersByTimeAsync(6000);
    expect(visiblePhoto()).toBe('Photo 1');
});

it('reduced motion starts paused but still permits manual navigation', async () => {
    vi.spyOn(window, 'matchMedia').mockReturnValue({ matches: true });
    await import('../../resources/js/app.js');
    await vi.advanceTimersByTimeAsync(4000);
    expect(visiblePhoto()).toBe('Photo 1');
    document.querySelector('[data-carousel-next]').click();
    expect(visiblePhoto()).toBe('Photo 2');
});

it('a single photo remains visible without requiring slideshow controls', async () => {
    document.body.innerHTML = '<div data-resource-carousel="single"><img data-carousel-slide alt="Only photo"></div>';
    await import('../../resources/js/app.js');
    await vi.advanceTimersByTimeAsync(4000);
    expect(visiblePhoto()).toBe('Only photo');
});

it('live availability refresh preserves the selected photo', async () => {
    document.body.innerHTML = `<div data-availability-list>${gallery()}</div>`;
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, redirected: false, text: async () => `<div data-availability-list>${gallery()}</div>` }));
    await import('../../resources/js/app.js');
    document.querySelector('[data-carousel-go="4"]').click();
    await vi.advanceTimersByTimeAsync(2000);
    expect(visiblePhoto()).toBe('Photo 6');
});
