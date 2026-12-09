// The colour the theme paints a block's target in (gradient backgrounds): the parent asks the stage
// for a block's target or part and takes only the latest answer for it — the Blend strip's From
// when no Background is chosen.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ref, type Ref } from 'vue'
import { useCanvasBridge } from '@/composables/useCanvasBridge'

function bridgeWithFrame() {
  const postMessage = vi.fn()
  const iframe = ref({
    src: 'https://site.test/_preview/tok',
    contentWindow: { postMessage },
  } as unknown as HTMLIFrameElement)
  const bridge = useCanvasBridge(iframe as Ref<HTMLIFrameElement | null>)
  return { bridge, postMessage }
}

function reply(nonce: string, data: Record<string, unknown>): void {
  window.dispatchEvent(
    new MessageEvent('message', { data: { type: 'thallo:fill-state', nonce, ...data } }),
  )
}

describe('requestFill', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('asks the stage for a target and resolves its reply, keyed by block, target and seq', async () => {
    const { bridge, postMessage } = bridgeWithFrame()
    const answer = bridge.requestFill('blk1', 'root')
    const sent = postMessage.mock.calls[0]![0] as Record<string, unknown>
    expect(sent).toMatchObject({ type: 'thallo:fill-request', id: 'blk1', target: 'root' })
    // Another block's, another target's, another seq's and a foreign nonce's replies are not it.
    reply(bridge.nonce, { id: 'blk2', target: 'root', seq: sent.seq, fill: 'rgb(9, 9, 9)' })
    reply(bridge.nonce, { id: 'blk1', target: 'link', seq: sent.seq, fill: 'rgb(9, 9, 9)' })
    reply(bridge.nonce, { id: 'blk1', target: 'root', seq: 999, fill: 'rgb(9, 9, 9)' })
    reply('WRONG', { id: 'blk1', target: 'root', seq: sent.seq, fill: 'rgb(9, 9, 9)' })
    reply(bridge.nonce, { id: 'blk1', target: 'root', seq: sent.seq, fill: 'rgb(1, 2, 3)' })
    await expect(answer).resolves.toBe('rgb(1, 2, 3)')
  })

  it('resolves null for a target the theme paints nothing on, and after a second unanswered', async () => {
    const { bridge, postMessage } = bridgeWithFrame()
    const none = bridge.requestFill('blk1', 'root')
    const sent = postMessage.mock.calls[0]![0] as Record<string, unknown>
    reply(bridge.nonce, { id: 'blk1', target: 'root', seq: sent.seq, fill: null })
    await expect(none).resolves.toBeNull()
    const silent = bridge.requestFill('blk1', 'title')
    vi.advanceTimersByTime(1000)
    await expect(silent).resolves.toBeNull()
  })

  it('settles an older request with null when a newer one for the target is sent', async () => {
    const { bridge } = bridgeWithFrame()
    const first = bridge.requestFill('blk1', 'root')
    bridge.requestFill('blk1', 'root')
    await expect(first).resolves.toBeNull()
  })
})
