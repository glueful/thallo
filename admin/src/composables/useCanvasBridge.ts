import type { Ref } from 'vue'
import type { ForceHoverRequest } from '@/editor/stage/stageHover'

// Canvas-side half of the preview bridge (visual-canvas spec §3). The iframe may
// be cross-origin, so everything is postMessage: the parent says hello with a
// crypto-random NONCE; the bridge echoes it on every message; this composable
// DROPS anything without the nonce (correlation, not auth — stale frames and
// same-window noise can never impersonate the active canvas session).
//
// targetOrigin pin (spec review P2): derived LAZILY from the iframe's actual
// src (the server-decided theme_url), never from sitePreviewUrl — and computed
// per post, so re-mints that change the src are respected automatically. '*'
// only when parsing is impossible (the messages carry no secrets).

interface BridgeMessage {
  type?: string
  nonce?: string
  id?: string
  ids?: string[]
  delta?: number
  field?: string
  html?: string
  text?: string
  y?: number
  rect?: { x?: number; y?: number }
  parent?: string | null
  slot?: string
  /** The structure picker's chosen preset key (spec §6.2). */
  preset?: string
  /** stage-state: the stage shows a layout's placeholder page. */
  placeholder?: boolean
  /** stage-state: what the stage's head was rendered with (block typeface plan Task 11). */
  appearance_fingerprint?: unknown
  /** `thallo:history`: undo or redo, asked for from the stage. Validated before use. */
  direction?: string
}

/** Iframe-viewport anchor point forwarded with stage intents (add-after picker). */
export interface BridgeAnchor {
  x: number
  y: number
}

/** A stage click's modifiers (visual builder spec §5.5): shift extends, cmd/ctrl toggles. */
export interface SelectModifiers {
  shift: boolean
  meta: boolean
}

/** A drop zone as the stage derives it from real slot geometry (visual builder spec §5.3). */
export interface StageZone {
  parent: string | null
  slot: string | null
  index: number
  layout: 'linear-vertical' | 'linear-horizontal' | 'other'
}

const LAYOUTS = new Set(['linear-vertical', 'linear-horizontal', 'other'])

/** The zone a message claims, or null when any part of it is malformed. */
function stageZoneOf(value: unknown): StageZone | null {
  if (typeof value !== 'object' || value === null) return null
  const z = value as Record<string, unknown>
  const parent = z.parent === null ? null : typeof z.parent === 'string' ? z.parent : undefined
  const slot = z.slot === null ? null : typeof z.slot === 'string' ? z.slot : undefined
  if (parent === undefined || slot === undefined) return null
  if (typeof z.index !== 'number' || !Number.isInteger(z.index) || z.index < 0) return null
  if (typeof z.layout !== 'string' || !LAYOUTS.has(z.layout)) return null
  return { parent, slot, index: z.index, layout: z.layout as StageZone['layout'] }
}

/** The session's block ids: empty for a parent-originated (palette) session. */
function blockIdsOf(value: unknown): string[] | null {
  if (!Array.isArray(value)) return null
  return value.every((v) => typeof v === 'string') ? (value as string[]) : null
}

/** Grant kinds (editable-string-fields spec §4) — decided by the parent's matrix. */
export type EditKind = 'rich' | 'string' | 'text'

/**
 * stage-refresh outcomes (dom-patching spec §1; 'stale' = the fetch was older than displayed;
 * 'failed' = a fragment patch was refused by the stage, visual builder spec §3.5).
 */
export type StageRefreshMode = 'patched' | 'reload' | 'busy' | 'stale' | 'failed'

/** The ack: the mode, and the revision pair the fetched page carried (visual builder spec §3.5). */
export interface StageRefreshResult {
  mode: StageRefreshMode
  epoch: string | null
  revision: number | null
  /** The style class generation the fetched page was rendered from (visual builder spec §4.3). */
  style_generation: number | null
}

/** The fragment patch of an accepted apply (visual builder spec §3.5). */
export interface StageFragments {
  epoch: string
  revision: number
  /** The pair the stage must display for the patch to apply: the apply's baseline. */
  baseline_epoch: string
  baseline_revision: number
  /** The style class generation the fragments were rendered from (spec §4.3). */
  style_generation?: number
  /** Root block id => the server-rendered wrapper. */
  fragments: Record<string, string>
}

/** What a block's target or part renders in, as the stage computes it (block typeface plan Task 10). */
export interface ComputedTypography {
  weight: number
  style: 'normal' | 'italic' | 'oblique'
}

const FONT_STYLES = new Set(['normal', 'italic', 'oblique'])

export function useCanvasBridge(iframeRef: Ref<HTMLIFrameElement | null>) {
  const nonce = Array.from(crypto.getRandomValues(new Uint8Array(16)))
    .map((b) => b.toString(16).padStart(2, '0'))
    .join('')

  let selectCb: ((id: string, modifiers: SelectModifiers) => void) | null = null
  let deselectCb: ((id: string) => void) | null = null
  let hoverCb: ((id: string) => void) | null = null
  let indexCb: ((ids: string[]) => void) | null = null
  let stageStateCb: ((placeholder: boolean, fingerprint: string | null) => void) | null = null
  let moveCb: ((id: string, delta: 1 | -1) => void) | null = null
  let dragProposeCb: ((session: string, blocks: string[], zone: StageZone | null) => void) | null =
    null
  let blockDropCb: ((session: string, blocks: string[], zone: StageZone) => void) | null = null
  let dragCancelCb: ((session: string) => void) | null = null
  let duplicateCb: ((id: string) => void) | null = null
  let deleteRequestCb: ((id: string, anchor: BridgeAnchor | null) => void) | null = null
  let addAfterCb: ((id: string) => void) | null = null
  let slotAddCb: ((parent: string | null, slot: string) => void) | null = null
  // The structure picker (container-layout spec §6.2): the stage renders the offered tiles and
  // posts back a choice or a skip, naming the container both times.
  let structureChooseCb: ((id: string, preset: string) => void) | null = null
  let structureSkipCb: ((id: string) => void) | null = null
  let gridFillCb: ((id: string) => void) | null = null
  let historyCb: ((direction: 'undo' | 'redo') => void) | null = null
  let editRequestCb: ((id: string, field: string) => void) | null = null
  let editStartCb: ((id: string) => void) | null = null
  let editEndCb: ((id: string) => void) | null = null
  let scrollCb: ((y: number) => void) | null = null
  let sessionExpiredCb: (() => void) | null = null
  let textChangedCb:
    | ((id: string, field: string, payload: { html?: string; text?: string }) => void)
    | null = null
  let flushResolve: (() => void) | null = null
  let pendingRefresh: { id: string; resolve: (result: StageRefreshResult) => void } | null = null
  let refreshSeq = 0
  // Computed typography: one pending request per (block, target), the latest seq only.
  const typographyPending = new Map<
    string,
    { seq: number; resolve: (value: ComputedTypography | null) => void; timer: number }
  >()
  let typographySeq = 0
  const typographyKey = (id: string, target: string) => `${id}\u0000${target}`
  function settleTypography(key: string, value: ComputedTypography | null): void {
    const pending = typographyPending.get(key)
    if (!pending) return
    typographyPending.delete(key)
    clearTimeout(pending.timer)
    pending.resolve(value)
  }

  // The theme's resting fill (gradient backgrounds): the same, per (block, target).
  const fillPending = new Map<
    string,
    { seq: number; resolve: (value: string | null) => void; timer: number }
  >()
  let fillSeq = 0
  function settleFill(key: string, value: string | null): void {
    const pending = fillPending.get(key)
    if (!pending) return
    fillPending.delete(key)
    clearTimeout(pending.timer)
    pending.resolve(value)
  }

  function targetOrigin(): string {
    const src = iframeRef.value?.src ?? ''
    try {
      return new URL(src, window.location.href).origin
    } catch {
      return '*'
    }
  }

  function post(message: Record<string, unknown>): void {
    // Plain data only: a reactive Proxy (a selection's ids, a drag's blocks) cannot be
    // structured-cloned, and postMessage would throw instead of posting.
    const plain = JSON.parse(JSON.stringify({ ...message, nonce })) as Record<string, unknown>
    iframeRef.value?.contentWindow?.postMessage(plain, targetOrigin())
  }

  function onMessage(event: MessageEvent): void {
    const data = (event.data ?? {}) as BridgeMessage
    if (data.nonce !== nonce) return
    if (data.type === 'thallo:block-select' && typeof data.id === 'string') {
      const m = data as { shift?: unknown; meta?: unknown }
      selectCb?.(data.id, { shift: m.shift === true, meta: m.meta === true })
    }
    // Stage Escape (keyboard-shortcuts spec §3): notification-only — the
    // bridge already cleared its own ring/toolbar.
    if (data.type === 'thallo:block-deselect' && typeof data.id === 'string') deselectCb?.(data.id)
    if (data.type === 'thallo:block-hover' && typeof data.id === 'string') hoverCb?.(data.id)
    if (data.type === 'thallo:blocks-index' && Array.isArray(data.ids)) {
      indexCb?.(data.ids.filter((v): v is string => typeof v === 'string'))
    }
    if (data.type === 'thallo:stage-state') {
      const fingerprint =
        typeof data.appearance_fingerprint === 'string' && data.appearance_fingerprint !== ''
          ? data.appearance_fingerprint
          : null
      stageStateCb?.(data.placeholder === true, fingerprint)
    }
    // Stage toolbar intents (stage-toolbar spec §1).
    if (data.type === 'thallo:block-move' && typeof data.id === 'string') {
      if (data.delta === 1 || data.delta === -1) moveCb?.(data.id, data.delta)
    }
    // Proposal drag (visual builder spec §5.3): a validated zone or nothing — a malformed zone
    // never reaches the coordinator.
    if (data.type === 'thallo:drag-propose' || data.type === 'thallo:block-drop') {
      const session = (data as { session?: unknown }).session
      const blocks = blockIdsOf((data as { blocks?: unknown }).blocks)
      const rawZone = (data as { zone?: unknown }).zone
      const zone = stageZoneOf(rawZone)
      if (typeof session === 'string' && blocks !== null) {
        // A null zone is a proposal (the session left every slot), never a drop.
        if (data.type === 'thallo:drag-propose' && (zone !== null || rawZone === null)) {
          dragProposeCb?.(session, blocks, zone)
        } else if (data.type === 'thallo:block-drop' && zone !== null) {
          blockDropCb?.(session, blocks, zone)
        }
      }
    }
    if (data.type === 'thallo:drag-cancel') {
      const session = (data as { session?: unknown }).session
      if (typeof session === 'string') dragCancelCb?.(session)
    }
    if (data.type === 'thallo:block-duplicate' && typeof data.id === 'string') {
      duplicateCb?.(data.id)
    }
    if (data.type === 'thallo:block-delete-request' && typeof data.id === 'string') {
      const deleteAnchor =
        typeof data.rect?.x === 'number' && typeof data.rect?.y === 'number'
          ? { x: data.rect.x, y: data.rect.y }
          : null
      deleteRequestCb?.(data.id, deleteAnchor)
    }
    if (data.type === 'thallo:block-add-after' && typeof data.id === 'string') {
      addAfterCb?.(data.id) // the Blocks tab arms "after this block"; no anchor rides along
    }
    if (
      data.type === 'thallo:slot-add' &&
      (data.parent === null || typeof data.parent === 'string') &&
      typeof data.slot === 'string'
    ) {
      slotAddCb?.(data.parent, data.slot) // the empty-slot +: the Blocks tab arms "into this slot"
    }
    if (
      data.type === 'thallo:structure-choose' &&
      typeof data.id === 'string' &&
      typeof data.preset === 'string'
    ) {
      structureChooseCb?.(data.id, data.preset)
    }
    if (data.type === 'thallo:structure-skip' && typeof data.id === 'string') {
      structureSkipCb?.(data.id)
    }
    if (
      data.type === 'thallo:history' &&
      (data.direction === 'undo' || data.direction === 'redo')
    ) {
      historyCb?.(data.direction) // ⌘Z pressed with focus in the stage: history is the page's
    }
    if (data.type === 'thallo:grid-fill' && typeof data.id === 'string') {
      gridFillCb?.(data.id) // an intent only: the page re-checks everything before it commits
    }
    // Edit-in-place (edit-in-place spec §3/§4; v4 field-addressed shapes).
    if (
      data.type === 'thallo:edit-request' &&
      typeof data.id === 'string' &&
      typeof data.field === 'string'
    ) {
      editRequestCb?.(data.id, data.field)
    }
    if (
      data.type === 'thallo:text-changed' &&
      typeof data.id === 'string' &&
      typeof data.field === 'string'
    ) {
      if (typeof data.html === 'string') {
        textChangedCb?.(data.id, data.field, { html: data.html })
      } else if (typeof data.text === 'string') {
        textChangedCb?.(data.id, data.field, { text: data.text })
      }
    }
    if (data.type === 'thallo:edit-flushed') {
      flushResolve?.()
      flushResolve = null
    }
    // Partial DOM patching (dom-patching spec §1): id-correlated ack — a slow
    // fetch or timeout can never resolve a LATER refresh's promise.
    if (data.type === 'thallo:stage-refreshed') {
      const ack = data as BridgeMessage & {
        refresh_id?: string
        mode?: string
        detail?: string
        epoch?: unknown
        revision?: unknown
        style_generation?: unknown
      }
      if (pendingRefresh !== null && ack.refresh_id === pendingRefresh.id) {
        const { resolve } = pendingRefresh
        pendingRefresh = null
        const mode = ack.mode
        resolve({
          mode: mode === 'patched' || mode === 'busy' || mode === 'stale' ? mode : 'reload',
          epoch: typeof ack.epoch === 'string' ? ack.epoch : null,
          revision: typeof ack.revision === 'number' ? ack.revision : null,
          style_generation: typeof ack.style_generation === 'number' ? ack.style_generation : null,
        })
      }
    }
    // A refused fragment patch (spec §3.5): the parent refreshes from accepted state.
    if (data.type === 'thallo:fragments-failed') {
      const ack = data as BridgeMessage & { refresh_id?: string }
      if (pendingRefresh !== null && ack.refresh_id === pendingRefresh.id) {
        const { resolve } = pendingRefresh
        pendingRefresh = null
        resolve({ mode: 'failed', epoch: null, revision: null, style_generation: null })
      }
    }
    // Auto-apply lifecycle + scroll preservation (auto-apply spec §1/§3).
    if (data.type === 'thallo:edit-start' && typeof data.id === 'string') {
      editStartCb?.(data.id)
    }
    if (data.type === 'thallo:edit-end' && typeof data.id === 'string') {
      editEndCb?.(data.id)
    }
    if (data.type === 'thallo:scroll' && typeof data.y === 'number') {
      scrollCb?.(data.y)
    }
    // A target's computed weight and style: only the latest request for it is answered.
    if (data.type === 'thallo:typography-state' && typeof data.id === 'string') {
      const state = data as BridgeMessage & {
        target?: unknown
        seq?: unknown
        weight?: unknown
        style?: unknown
      }
      if (typeof state.target === 'string') {
        const key = typographyKey(data.id, state.target)
        const pending = typographyPending.get(key)
        if (
          pending !== undefined &&
          state.seq === pending.seq &&
          typeof state.weight === 'number' &&
          Number.isFinite(state.weight) &&
          typeof state.style === 'string' &&
          FONT_STYLES.has(state.style)
        ) {
          settleTypography(key, {
            weight: state.weight,
            style: state.style as ComputedTypography['style'],
          })
        }
      }
    }
    // A target's resting fill: a colour, or null where the theme paints nothing.
    if (data.type === 'thallo:fill-state' && typeof data.id === 'string') {
      const state = data as BridgeMessage & { target?: unknown; seq?: unknown; fill?: unknown }
      if (typeof state.target === 'string') {
        const key = typographyKey(data.id, state.target)
        const pending = fillPending.get(key)
        if (
          pending !== undefined &&
          state.seq === pending.seq &&
          (state.fill === null || (typeof state.fill === 'string' && state.fill.length <= 200))
        ) {
          settleFill(key, state.fill as string | null)
        }
      }
    }
    // The stage is showing its expired page (regions-stage spec §6.5).
    if (data.type === 'thallo:session-expired') sessionExpiredCb?.()
  }

  window.addEventListener('message', onMessage)

  /** The MATCHING ack's result, or 'reload' after 4s (mid-reload stage, stale cached bridge). */
  function awaitAck(refreshId: string): Promise<StageRefreshResult> {
    return new Promise((resolve) => {
      pendingRefresh = { id: refreshId, resolve }
      setTimeout(() => {
        if (pendingRefresh?.id === refreshId) {
          // Clear BEFORE resolving (plan-review note): a late ack must
          // meet no stale resolver state.
          pendingRefresh = null
          resolve({ mode: 'reload', epoch: null, revision: null, style_generation: null })
        }
      }, 4000)
    })
  }

  return {
    nonce,
    hello(): void {
      post({ type: 'thallo:canvas-hello' })
    },
    onBlockSelect(cb: (id: string, modifiers: SelectModifiers) => void): void {
      selectCb = cb
    },
    onBlockDeselect(cb: (id: string) => void): void {
      deselectCb = cb
    },
    onBlockHover(cb: (id: string) => void): void {
      hoverCb = cb
    },
    onBlocksIndex(cb: (ids: string[]) => void): void {
      indexCb = cb
    },
    /**
     * What the stage shows, told on each load: whether it is a layout's placeholder page, and what
     * its head was rendered with (null from a theme that does not say).
     */
    onStageState(cb: (placeholder: boolean, fingerprint: string | null) => void): void {
      stageStateCb = cb
    },
    /** Ring `id` on the stage (with its toolbar); `ids` rings the whole sibling selection. */
    highlight(id: string, ids?: string[]): void {
      post(ids ? { type: 'thallo:highlight', id, ids } : { type: 'thallo:highlight', id })
    },
    scrollTo(id: string): void {
      post({ type: 'thallo:scroll-to', id })
    },
    /** Replay one block's entrance or Ken Burns drift on the stage, where motion is otherwise off. */
    playMotion(id: string): void {
      post({ type: 'thallo:motion-play', id })
    },
    onBlockMove(cb: (id: string, delta: 1 | -1) => void): void {
      moveCb = cb
    },
    onDragPropose(cb: (session: string, blocks: string[], zone: StageZone | null) => void): void {
      dragProposeCb = cb
    },
    onBlockDrop(cb: (session: string, blocks: string[], zone: StageZone) => void): void {
      blockDropCb = cb
    },
    onDragCancel(cb: (session: string) => void): void {
      dragCancelCb = cb
    },
    // Parent-originated drags (palette, outline) drive the stage's zones and indicator.
    dragBegin(session: string, blocks: string[]): void {
      post({ type: 'thallo:drag-begin', session, blocks })
    },
    dragHover(session: string, x: number, y: number): void {
      post({ type: 'thallo:drag-hover', session, x, y })
    },
    /** The coordinator's verdict on the stage's latest proposal for this session. */
    dragLegality(session: string, legal: boolean, reason = ''): void {
      post({ type: 'thallo:drag-legality', session, legal, reason })
    },
    /** The parent released over the stage: the bridge answers with the zone under the point. */
    dragDrop(session: string, x: number, y: number): void {
      post({ type: 'thallo:drag-drop', session, x, y })
    },
    dragEnd(session: string): void {
      post({ type: 'thallo:drag-end', session })
    },
    onBlockDuplicate(cb: (id: string) => void): void {
      duplicateCb = cb
    },
    onBlockDeleteRequest(cb: (id: string, anchor: BridgeAnchor | null) => void): void {
      deleteRequestCb = cb
    },
    onBlockAddAfter(cb: (id: string) => void): void {
      addAfterCb = cb
    },
    onSlotAdd(cb: (parent: string | null, slot: string) => void): void {
      slotAddCb = cb
    },
    /**
     * Publish the live structure offers (spec §6.2). The complete list is sent every time: an
     * offer missing from the latest message is one the stage must stop showing, which is what
     * makes a consumed offer disappear without a second message type.
     */
    publishStructureOffers(
      offers: {
        id: string
        presets: { key: string; label: string; enabled: boolean; reason?: string }[]
      }[],
    ): void {
      post({ type: 'thallo:structure-offer', offers })
    },
    onStructureChoose(cb: (id: string, preset: string) => void): void {
      structureChooseCb = cb
    },
    onStructureSkip(cb: (id: string) => void): void {
      structureSkipCb = cb
    },
    /**
     * Publish the stage's Fill empty cells buttons (spec §11.3). As with the structure offers the
     * complete list is sent every time, built from the same availability the inspector's button
     * reads: the stage draws exactly this and holds no opinion of its own.
     */
    publishGridFill(
      states: { id: string; enabled: boolean; preparing: boolean; reason?: string }[],
    ): void {
      post({ type: 'thallo:grid-fill-state', states })
    },
    onGridFill(cb: (id: string) => void): void {
      gridFillCb = cb
    },
    /** Undo or redo asked for from the stage, where a click leaves keyboard focus. */
    onHistory(cb: (direction: 'undo' | 'redo') => void): void {
      historyCb = cb
    },
    // Mirrors (stage-toolbar spec §1): posted ONLY after the tree committed.
    mirrorMove(id: string, neighbor: { beforeId: string } | { afterId: string }): void {
      post({ type: 'thallo:mirror-move', id, ...neighbor })
    },
    mirrorRemove(id: string): void {
      post({ type: 'thallo:mirror-remove', id })
    },
    mirrorDuplicate(sourceId: string, idMap: Record<string, string>): void {
      post({ type: 'thallo:mirror-duplicate', sourceId, idMap })
    },
    onEditRequest(cb: (id: string, field: string) => void): void {
      editRequestCb = cb
    },
    onTextChanged(
      cb: (id: string, field: string, payload: { html?: string; text?: string }) => void,
    ): void {
      textChangedCb = cb
    },
    onEditStart(cb: (id: string) => void): void {
      editStartCb = cb
    },
    onEditEnd(cb: (id: string) => void): void {
      editEndCb = cb
    },
    onScroll(cb: (y: number) => void): void {
      scrollCb = cb
    },
    onSessionExpired(cb: () => void): void {
      sessionExpiredCb = cb
    },
    restoreScroll(y: number): void {
      post({ type: 'thallo:restore-scroll', y })
    },
    editGrant(id: string, field: string, kind: EditKind, inherited = false): void {
      post({ type: 'thallo:edit-grant', id, field, kind, ...(inherited ? { inherited } : {}) })
    },
    /**
     * Flush any in-stage editing session before Apply (spec §4): resolves on
     * the bridge's unconditional edit-flushed ack, or after 200ms when no
     * bridge answers (a mid-reload stage must not wedge Apply).
     */
    editFlush(): Promise<void> {
      post({ type: 'thallo:edit-flush' })
      return new Promise((resolve) => {
        flushResolve = () => resolve()
        setTimeout(() => {
          flushResolve = null
          resolve()
        }, 200)
      })
    },
    /**
     * Ask the stage to patch itself in place from a fresh render of the
     * working copy (dom-patching spec §1/§4). Resolves the MATCHING ack's
     * mode, or 'reload' after 4s (mid-reload stage, stale cached bridge).
     */
    stageRefresh(): Promise<StageRefreshResult> {
      const refreshId = `r${++refreshSeq}-${nonce}`
      post({ type: 'thallo:stage-refresh', refresh_id: refreshId })
      return awaitAck(refreshId)
    },
    /**
     * Hand the stage an accepted apply's fragments to swap in place (visual builder spec
     * §3.5). Resolves the matching ack — 'patched', 'busy', 'stale' or 'failed' — or
     * 'reload' after 4s; anything but 'patched' or 'busy' means refresh from accepted state.
     */
    stageFragments(patch: StageFragments): Promise<StageRefreshResult> {
      const refreshId = `f${++refreshSeq}-${nonce}`
      post({ type: 'thallo:fragments', refresh_id: refreshId, ...patch })
      return awaitAck(refreshId)
    },
    /**
     * What `target` (a target or part name) of block `id` renders in. Resolves the stage's answer
     * to THIS request only: a newer request for the same target settles this one with null, as
     * does {@link dropTypography}; no answer within a second (an optional target the block does
     * not render, a stage mid-reload) is null too.
     */
    requestTypography(id: string, target: string): Promise<ComputedTypography | null> {
      const key = typographyKey(id, target)
      settleTypography(key, null)
      const seq = ++typographySeq
      post({ type: 'thallo:typography-request', id, target, seq })
      return new Promise((resolve) => {
        const timer = window.setTimeout(() => settleTypography(key, null), 1000)
        typographyPending.set(key, { seq, resolve, timer })
      })
    },
    /**
     * The colour the theme paints `target` of block `id` in when it has no Background of its own
     * (its `--t-surface-default`, resolved), or null where it paints nothing. Latest request only,
     * as {@link requestTypography}; unanswered within a second is null.
     */
    requestFill(id: string, target: string): Promise<string | null> {
      const key = typographyKey(id, target)
      settleFill(key, null)
      const seq = ++fillSeq
      post({ type: 'thallo:fill-request', id, target, seq })
      return new Promise((resolve) => {
        const timer = window.setTimeout(() => settleFill(key, null), 1000)
        fillPending.set(key, { seq, resolve, timer })
      })
    },
    /**
     * Show (or, with null, stop showing) a block's hover look on the stage without the pointer
     * (hover state spec §6.3): the stage marks every element the request names.
     */
    forceHover(request: ForceHoverRequest | null): void {
      post(
        request === null
          ? { type: 'thallo:force-hover', id: null, targets: [], part: null, scope: 'own' }
          : { type: 'thallo:force-hover', ...request },
      )
    },
    /** A selection change: every pending typography and fill request settles with null. */
    dropTypography(): void {
      for (const key of typographyPending.keys()) settleTypography(key, null)
      for (const key of fillPending.keys()) settleFill(key, null)
    },
    dispose(): void {
      window.removeEventListener('message', onMessage)
    },
  }
}

export type CanvasBridge = ReturnType<typeof useCanvasBridge>
