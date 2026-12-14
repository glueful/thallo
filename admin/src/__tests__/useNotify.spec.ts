import { beforeEach, expect, it, vi } from 'vitest'

const add = vi.hoisted(() => vi.fn())
vi.mock('@nuxt/ui/composables/useToast', () => ({ useToast: () => ({ add }) }))
import { useNotify } from '@/composables/useNotify'

beforeEach(() => void add.mockReset())

it('a warning goes by itself, unless it is one that stays until it is closed', () => {
  useNotify().warning('Look', 'There')
  useNotify().warning('Look', 'There', { stays: true })
  expect(add.mock.calls[0]![0]).not.toHaveProperty('duration')
  expect(add.mock.calls[1]![0]).toMatchObject({ title: 'Look', description: 'There', duration: 0 })
})
