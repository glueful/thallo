<script setup lang="ts">
// Why confirming a review changed nothing, or that nobody can tell whether it did.
defineProps<{
  message: string
  list: string[]
  /** Somebody else was first: things are as they were to be, and that is no failure. */
  done?: boolean
}>()
</script>

<template>
  <div
    v-if="message"
    :role="done ? 'status' : 'alert'"
    class="text-sm"
    :class="done ? 'text-default' : 'text-error'"
    data-test="theme-confirm-message"
  >
    <p class="wrap-anywhere">{{ message }}</p>
    <ul v-if="list.length" class="mt-1 max-h-40 list-disc overflow-y-auto pl-5">
      <li v-for="(row, i) in list" :key="i" class="wrap-anywhere">{{ row }}</li>
    </ul>
  </div>
</template>
