import { describe, expect, it } from 'vitest'
import { AUDIT_ACTIONS, AUDIT_CATEGORIES, auditActionMeta } from '@/queries/audit'

const NAMES = [
  'theme.installed',
  'theme.duplicated',
  'theme.replaced',
  'theme.restored',
  'theme.deleted',
]

describe('the audit log filters', () => {
  it('offer the changes of themes, under the names the server records', () => {
    expect(AUDIT_CATEGORIES).toContain('themes')
    expect(AUDIT_ACTIONS).toEqual(expect.arrayContaining(NAMES))
    expect(auditActionMeta('theme.installed').label).toBe('Theme installed')
    expect(auditActionMeta('theme.duplicated').label).toBe('Theme duplicated')
    expect(auditActionMeta('theme.replaced').label).toBe('Theme replaced')
    expect(auditActionMeta('theme.restored').label).toBe('Theme restored')
    expect(auditActionMeta('theme.deleted').label).toBe('Theme deleted')
  })
})
