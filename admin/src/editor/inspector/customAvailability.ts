// Where the inspector offers Custom (custom style values spec §4.1, §5). A block's own style offers
// it on a path whose target — or, on a part's tab, the part — the type's `custom_targets` names;
// elsewhere on a block it is shown disabled, since the template cannot draw it. A style class has
// no target and always offers it. Page, region and layout frame styles never do.
import type { BlockType } from '@/queries/blockTypes'
import type { CustomAvailability } from '@/style/literal'

export type InspectorContext = 'block' | 'class' | 'region' | 'part'

/** The target a style path lands on: the type's map entry for the path or its group, else root. */
export function targetOf(type: BlockType | null, path: string, group: string): string {
  const map = (type?.style_targets as { map?: Record<string, unknown> } | null | undefined)?.map
  const mapped = map?.[path] ?? map?.[group]
  return typeof mapped === 'string' ? mapped : 'root'
}

function forType(
  type: BlockType | null,
  path: string,
  group: string,
  part: string | null,
): CustomAvailability | undefined {
  const supported = type?.custom_targets
  // A type that does not say (a synthetic or older one) offers nothing rather than a false reason.
  if (!Array.isArray(supported)) return undefined
  return supported.includes(part ?? targetOf(type, path, group)) ? 'on' : 'needs-template'
}

/**
 * Whether a row offers Custom here. With several blocks selected, every one must draw it; one that
 * does not say leaves it off.
 */
export function customAvailability(
  context: InspectorContext | undefined,
  types: readonly (BlockType | null)[],
  path: string,
  group: string,
  part: string | null = null,
): CustomAvailability | undefined {
  const where = context ?? 'block'
  if (where === 'class') return 'on'
  if (where !== 'block' && where !== 'part') return undefined
  if (types.length === 0) return undefined
  let out: CustomAvailability = 'on'
  for (const type of types) {
    const one = forType(type, path, group, where === 'part' ? part : null)
    if (one === undefined) return undefined
    if (one === 'needs-template') out = 'needs-template'
  }
  return out
}
