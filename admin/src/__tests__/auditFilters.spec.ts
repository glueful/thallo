import { describe, expect, it } from 'vitest'
import { AUDIT_ACTIONS, AUDIT_CATEGORIES, auditActionMeta } from '@/queries/audit'

describe('the audit log filters', () => {
  it('offer the changes of themes, under the names the server records', () => {
    expect(AUDIT_CATEGORIES).toContain('themes')
    expect(AUDIT_ACTIONS).toEqual(expect.arrayContaining(['theme.installed', 'theme.duplicated']))
    expect(auditActionMeta('theme.installed').label).toBe('Theme installed')
    expect(auditActionMeta('theme.duplicated').label).toBe('Theme duplicated')
  })
})
