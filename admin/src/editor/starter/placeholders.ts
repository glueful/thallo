import type { BlockInstance } from '@/fields/components/blocks/useBlockListOps'
import type { Placeholder } from '@/queries/patterns'

// A starter page's placeholders (theme blocks and pages design: "After inserting, the editor lists
// the page's placeholders and takes the author to each"). The server names each by a path into the
// page's blocks; once the blocks have ids, a placeholder is held by its block's id and field, so it
// still finds its field after blocks are moved. They are ordinary empty fields: nothing is stored.

/** One thing left to fill in, held by the id of its block. */
export interface PlaceholderTarget {
  key: string
  block: string
  /**
   * The block's field (`data.<field>`), or null when the placeholder points elsewhere in the block
   * (its settings, or the block itself): then it takes the author to the block only.
   */
  field: string | null
  /** Where inside the field's value (or the block, when `field` is null) it points. */
  rest: (string | number)[]
  kind: string
  label: string
  /** What was there when the page was inserted: a stand-in left as it is is not done. */
  initial: string
}

/**
 * The placeholders of inserted blocks, each turned to its block's id and field. The field may be
 * empty or missing (a picture that was not copied). A path into the block but not into its fields
 * (its settings) goes to the block. Only a path that reaches no block is dropped.
 */
export function placeholderTargets(
  blocks: readonly BlockInstance[],
  placeholders: readonly Placeholder[],
): PlaceholderTarget[] {
  const found: PlaceholderTarget[] = []
  placeholders.forEach((placeholder, n) => {
    const at = Array.isArray(placeholder.at) ? resolve(blocks, placeholder.at) : null
    if (at === null) return
    const target = {
      key: `${at.block.id}:${at.field ?? ''}:${n}`,
      block: at.block.id,
      field: at.field,
      rest: at.rest,
      kind: String(placeholder.kind),
      label: String(placeholder.label),
      initial: '',
    }
    target.initial = fingerprint(placeholderValue(at.block, target))
    found.push(target)
  })
  return found
}

function resolve(
  blocks: readonly BlockInstance[],
  path: readonly (string | number)[],
): { block: BlockInstance; field: string | null; rest: (string | number)[] } | null {
  let list: readonly unknown[] = blocks
  let i = 0
  while (i < path.length) {
    const index = path[i]
    if (typeof index !== 'number') return null
    const block = list[index] as BlockInstance | undefined
    if (block === undefined || typeof block !== 'object' || block === null) return null
    if (path[i + 1] !== 'data' || typeof path[i + 2] !== 'string')
      return { block, field: null, rest: path.slice(i + 1) as (string | number)[] }
    const field = path[i + 2] as string
    // A field left out (a picture that was not copied) is an empty field: still the place to go.
    const value = (block.data as Record<string, unknown> | undefined)?.[field]
    const next = path[i + 3]
    // Deeper into a list of blocks: go on with the block inside.
    if (Array.isArray(value) && typeof next === 'number' && path[i + 4] === 'data') {
      list = value
      i += 3
      continue
    }
    return { block, field, rest: path.slice(i + 3) as (string | number)[] }
  }
  return null
}

/** Whether a value has been filled in: `#`, an empty text or an empty list is not. */
export function isFilled(value: unknown): boolean {
  if (value === null || value === undefined) return false
  if (typeof value === 'string') return value.trim() !== '' && value.trim() !== '#'
  if (Array.isArray(value)) return value.some(isFilled)
  if (typeof value === 'object') {
    // A link is filled by where it goes; its text was kept from the page.
    const record = value as Record<string, unknown>
    if ('url' in record) return isFilled(record.url)
    return Object.values(record).some(isFilled)
  }
  return true
}

/**
 * Done: filled, and no longer what the page came with — a stand-in (a sample link, a theme's
 * picture) the author has not changed is still to do.
 */
export function isDone(block: BlockInstance, target: PlaceholderTarget): boolean {
  const value = placeholderValue(block, target)
  return isFilled(value) && fingerprint(value) !== target.initial
}

function fingerprint(value: unknown): string {
  return JSON.stringify(value ?? null)
}

/** The block with this id anywhere in the document's fields, or null. */
export function findBlockById(fields: Record<string, unknown>, id: string): BlockInstance | null {
  const visit = (value: unknown): BlockInstance | null => {
    if (Array.isArray(value)) {
      for (const item of value) {
        const hit = visit(item)
        if (hit) return hit
      }
      return null
    }
    if (value === null || typeof value !== 'object') return null
    const record = value as Partial<BlockInstance>
    if (typeof record.id === 'string' && typeof record.type === 'string') {
      if (record.id === id) return record as BlockInstance
      return visit(Object.values(record.data ?? {}))
    }
    return null
  }
  return visit(Object.values(fields))
}

/**
 * What the placeholder points at now. Where the path goes deeper than the value does (a picture's
 * `alt` once the picture is a media id), the value it reached is what counts.
 */
export function placeholderValue(
  block: BlockInstance,
  target: Pick<PlaceholderTarget, 'field' | 'rest'>,
): unknown {
  let value: unknown = target.field === null ? block : block.data?.[target.field]
  for (const key of target.rest) {
    if (value === null || typeof value !== 'object') return value
    value = (value as Record<string | number, unknown>)[key]
  }
  return value
}

/**
 * A block's own row for a field in the inspector: a child block's card shown inside it has rows
 * of its own, under the same names, and is passed over. Field names are schema names (letters,
 * digits, `_` and `-`), so they are safe inside the selector; any other name finds nothing.
 */
export function ownFieldRow(root: ParentNode, field: string): HTMLElement | null {
  if (!/^[\w-]+$/.test(field)) return null
  return (
    [...root.querySelectorAll<HTMLElement>(`[data-block-field="${field}"]`)].find(
      (row) => !row.parentElement?.closest('[data-block-field]'),
    ) ?? null
  )
}

/** Where the author types in a row, before any control around it (a toolbar's buttons). */
export function typingTarget(row: HTMLElement): HTMLElement | null {
  return (
    row.querySelector<HTMLElement>(
      '[contenteditable="true"], input:not([type="hidden"]):not([disabled]), textarea:not([disabled]), select:not([disabled])',
    ) ?? row.querySelector<HTMLElement>('button:not([disabled])')
  )
}
