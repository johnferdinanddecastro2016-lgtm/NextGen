import { afterEach, expect, it, vi } from 'vitest';

afterEach(() => {
    window.dispatchEvent(new Event('pagehide'));
    vi.useRealTimers();
    document.body.innerHTML = '';
});

it('shows the full booking total for GCash and bank transfer instead of the deposit', async () => {
    vi.resetModules();
    vi.useFakeTimers();
    document.body.innerHTML = `<form data-booking-form data-deposit-percentage="35">
        <select name="resource_id"><option value="1" data-name="Test room" data-type="Room" data-capacity="2" data-rate="1000">Room</option></select>
        <input type="date" name="check_in" value="2026-12-01"><input type="date" name="check_out" value="2026-12-03">
        <div data-cottage-units><input name="units" value="1"></div>
        <select name="payment_method"><option value="cash">Cash</option><option value="gcash">GCash</option><option value="bank_transfer">Bank transfer</option></select>
        <img data-booking-image><span data-booking-placeholder></span>
        ${['name', 'type', 'capacity', 'rate', 'duration', 'total', 'deposit'].map(name => `<span data-booking-${name}></span>`).join('')}
        <span data-booking-payment-label></span>
    </form>`;
    await import('../../resources/js/app.js');
    const method = document.querySelector('[name="payment_method"]');

    for (const value of ['gcash', 'bank_transfer']) {
        method.value = value;
        method.dispatchEvent(new Event('change'));
        expect(document.querySelector('[data-booking-payment-label]').textContent).toBe('Full payment (100%)');
        expect(document.querySelector('[data-booking-deposit]').textContent).toContain('2,000.00');
    }
    method.value = 'cash';
    method.dispatchEvent(new Event('change'));
    expect(document.querySelector('[data-booking-deposit]').textContent).toContain('700.00');
});
