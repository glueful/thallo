// The colour the theme paints a block's target in when it has no Background of its own (gradient
// backgrounds): the element's `--t-surface-default`, resolved by the stage. The Blend strip starts
// from it, as the page's gradient does. The stage editor provides it; the Style tab asks again after
// each stage render.
import type { InjectionKey, Ref } from 'vue'

export interface StageFill {
  /** The resolved colour, or null when the theme paints nothing there (or the stage cannot say). */
  request(id: string, target: string): Promise<string | null>
  /** Counts the stage's renders: what was measured may be stale. */
  renders: Readonly<Ref<number>>
}

export const StageFillKey: InjectionKey<StageFill> = Symbol('thallo-stage-fill')
