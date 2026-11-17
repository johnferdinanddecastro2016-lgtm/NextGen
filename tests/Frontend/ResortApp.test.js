import { mount, flushPromises } from '@vue/test-utils';
import { beforeEach, afterEach, it, expect, vi } from 'vitest';
import ResortApp from '../../resources/js/ResortApp.vue';

vi.mock('../../resources/js/ResortChart.vue', () => ({ default: { template: '<div>Activity chart</div>' } }));
let wrapper;
beforeEach(() => {
    window.history.replaceState({}, '', '/');
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue({ ok: true, json: async () => ({ user: null, policies: { resort_name: 'Test resort' }, csrf: 'token' }) }));
});
afterEach(() => { wrapper?.unmount(); vi.unstubAllGlobals(); });

it('opens on login with a public resort option', async () => {
    wrapper = mount(ResortApp);
    await flushPromises();
    expect(wrapper.text()).toContain('Welcome back');
    expect(wrapper.find('input[name="password"]').attributes('type')).toBe('password');
    expect(wrapper.text()).toContain('Browse the resort');
    expect(wrapper.text()).not.toContain('Owner dashboard');
});

it('displays public listing empty state when no spaces match', async () => {
    window.history.replaceState({}, '', '/resort');
    fetch.mockImplementation(async url => ({ ok: true, json: async () => url.includes('session') ? { user: null, policies: {}, csrf: 'token' } : { data: [], current_page: 1, last_page: 1 } }));
    wrapper = mount(ResortApp);
    await flushPromises();
    expect(wrapper.text()).toContain('No spaces match these filters');
    expect(wrapper.text()).toContain('Find your reservation');
});

it('shows backend authentication errors to the user', async () => {
    wrapper = mount(ResortApp);
    await flushPromises();
    fetch.mockResolvedValueOnce({ ok: false, status: 422, json: async () => ({ errors: { login: ['Invalid credentials or inactive account.'] } }) });
    await wrapper.find('input[name="login"]').setValue('staff');
    await wrapper.find('input[name="password"]').setValue('wrong');
    await wrapper.find('form').trigger('submit');
    await flushPromises();
    expect(wrapper.find('[role="alert"]').text()).toContain('Invalid credentials');
});

it('renders customer supplied listing text without executing HTML', async () => {
    window.history.replaceState({}, '', '/resort');
    fetch.mockImplementation(async url => ({ ok: true, json: async () => url.includes('session') ? { user: null, policies: {}, csrf: 'token' } : { data: [{ id: 1, name: '<script>alert(1)</script>', type: 'Room', rate: 1000, capacity: 2 }], last_page: 1 } }));
    wrapper = mount(ResortApp);
    await flushPromises();
    expect(wrapper.text()).toContain('<script>alert(1)</script>');
    expect(wrapper.find('script').exists()).toBe(false);
});

it('looks up by reference and contact number and directs payment proof to the linked account', async () => {
    window.history.replaceState({}, '', '/resort');
    const booking = { reference: 'NPR-TEST', resource: 'Room 1', status: 'pending', total_amount: 1000, balance: 1000, deposit_due: 350, pending_amount: 350, payment_method: 'gcash', payments: [{ id: 1, method: 'gcash', amount: 350, status: 'pending' }] };
    fetch.mockImplementation(async url => ({ ok: true, json: async () => url.endsWith('session') ? { user: null, policies: {}, csrf: 'token' } : url.endsWith('lookup') ? booking : { data: [], last_page: 1 } }));
    wrapper = mount(ResortApp);
    await flushPromises();
    const lookupForm = wrapper.findAll('form').find(form => form.text().includes('Registered contact number'));
    await lookupForm.find('input').setValue('NPR-TEST');
    await lookupForm.find('input[type="tel"]').setValue('09171234567');
    await lookupForm.trigger('submit');
    await flushPromises();

    const lookupRequest = fetch.mock.calls.find(([url]) => url.endsWith('lookup'))[1];
    expect(JSON.parse(lookupRequest.body)).toEqual({ reference: 'NPR-TEST', phone: '09171234567' });
    expect(wrapper.text()).toContain('350.00 is awaiting confirmation');
    expect(wrapper.text()).toContain('sign in to your linked customer account');
    expect(wrapper.findAll('form').some(form => form.text().includes('Submit GCash or bank payment proof'))).toBe(false);
});
