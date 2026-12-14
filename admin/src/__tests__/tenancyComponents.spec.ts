import { describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import DomainVerifyInstructions from '@/components/tenancy/DomainVerifyInstructions.vue'
import EnablementPanel from '@/components/tenancy/EnablementPanel.vue'
import DiagnoseReport from '@/components/tenancy/DiagnoseReport.vue'
import { TENANT_ROLES } from '@/queries/tenantMembers'

const UButton = { template: '<button><slot /></button>' }
const UBadge = { template: '<span><slot /></span>' }
const UProgress = { template: '<div />' }
const FirstTenantConfirmForm = { template: '<div data-testid="first-tenant-confirm" />' }

describe('tenancy components', () => {
  it('renders both DNS TXT coordinates', () => {
    const wrapper = mount(DomainVerifyInstructions, {
      props: { name: '_thallo-verify.example.com', value: 'token123' },
      global: { stubs: { UButton } },
    })
    expect(wrapper.text()).toContain('_thallo-verify.example.com')
    expect(wrapper.text()).toContain('token123')
  })

  it('shows which workspace roles cannot see costs', () => {
    const message =
      "Workspace roles admin can manage commerce but can't see costs. If they should, add " +
      'commerce.costs.view (and commerce.costs.edit) to them in config/tenancy.php.'
    const wrapper = mount(DiagnoseReport, {
      props: {
        report: {
          ok: true,
          sections: { cost_permissions: { status: 'info', detail: { roles: ['admin'], message } } },
        },
      },
      global: { stubs: { UButton, UBadge } },
    })
    const section = wrapper.get('[data-testid="diagnose-section-cost_permissions"]')
    expect(section.text()).toContain(message)
    expect(section.text()).not.toContain('"roles"')
  })

  it('offers exactly the ratified membership roles', () => {
    expect(TENANT_ROLES).toEqual(['owner', 'admin', 'member', 'viewer'])
  })

  it('uses pending tenant data to resume retrofitting', async () => {
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'retrofitting',
          enabled: false,
          schema_state: 'none',
          progress: 75,
          reloading: false,
          mode: 'bootstrap_default',
          pending_slug: 'default',
          pending_name: 'Default',
          failure: null,
          cli_fallback: null,
        },
      },
      global: { stubs: { UButton, UBadge, UProgress, FirstTenantConfirmForm } },
    })
    await wrapper.find('[data-testid="enablement-action-confirm"]').trigger('click')
    expect(wrapper.emitted('confirm')?.[0]).toEqual([{ slug: 'default', name: 'Default' }])
  })

  it('disabled_widened awaiting verification settles via disable, never begin', async () => {
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'disabled_widened',
          enabled: false,
          schema_state: 'widened',
          progress: 100,
          reloading: true,
          mode: 'bootstrap_default',
          pending_slug: null,
          pending_name: null,
          failure: null,
          cli_fallback: null,
        },
      },
      global: { stubs: { UButton, UBadge, UProgress, FirstTenantConfirmForm } },
    })
    expect(wrapper.text()).toContain('Verify and finish disable')
    await wrapper.find('[data-testid="enablement-action-disable"]').trigger('click')
    expect(wrapper.emitted('action')?.[0]).toEqual(['disable'])
  })

  it('settled disabled_widened offers an explicit re-enable, not a bare Continue', async () => {
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'disabled_widened',
          enabled: false,
          schema_state: 'widened',
          progress: 100,
          reloading: false,
          mode: 'bootstrap_default',
          pending_slug: null,
          pending_name: null,
          failure: null,
          cli_fallback: null,
        },
      },
      global: { stubs: { UButton, UBadge, UProgress, FirstTenantConfirmForm } },
    })
    expect(wrapper.text()).toContain('Re-enable workspaces')
    expect(wrapper.text()).not.toContain('Continue')
    await wrapper.find('[data-testid="enablement-action-begin"]').trigger('click')
    expect(wrapper.emitted('action')?.[0]).toEqual(['begin'])
  })

  it('falls back to the confirm form when retry data is missing', () => {
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'retrofitting',
          enabled: false,
          schema_state: 'none',
          progress: 75,
          reloading: false,
          mode: 'bootstrap_default',
          pending_slug: null,
          pending_name: null,
          failure: null,
          cli_fallback: null,
        },
      },
      global: { stubs: { UButton, UBadge, UProgress, FirstTenantConfirmForm } },
    })
    expect(wrapper.find('[data-testid="first-tenant-confirm"]').exists()).toBe(true)
  })

  it('names what stands in the way and keeps Enable off until it is cleared', () => {
    // Enabling was refused with a data collection defined, but only after the extension had been
    // installed and migrated; nothing on the screen said so first.
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'off',
          enabled: false,
          schema_state: 'narrow',
          progress: 0,
          reloading: false,
          mode: 'off',
          pending_slug: null,
          pending_name: null,
          failure: null,
          cli_fallback: null,
          blockers: [{ code: 'collections', message: 'A data collection is defined.' }],
        },
      },
    })

    expect(wrapper.find('[data-testid="enablement-blockers"]').text()).toContain(
      'A data collection is defined.',
    )
    expect(
      wrapper.find('[data-testid="enablement-action-begin"]').attributes('disabled'),
    ).toBeDefined()
  })

  it('says what keeps workspaces from finishing', () => {
    const wrapper = mount(EnablementPanel, {
      props: {
        status: {
          step: 'reloading',
          enabled: true,
          schema_state: 'widened',
          progress: 90,
          reloading: true,
          mode: 'none',
          pending_slug: 'main',
          pending_name: 'Main',
          failure: null,
          cli_fallback: null,
          blockers: [],
          waiting_for: [{ code: 'tables', message: 'These tables are not kept apart yet: a, b.' }],
        },
      },
    })

    expect(wrapper.find('[data-testid="enablement-waiting-for"]').text()).toContain('a, b.')
    expect(wrapper.find('[data-testid="enablement-reload-continue"]').exists()).toBe(true)
  })
})
