<script setup lang="ts">
// Beside a Save that is off because the form's values could not be read: why it is off.
withDefaults(defineProps<{ what?: string }>(), { what: 'These settings' })
</script>

<template>
  <p class="max-w-56 text-xs text-error" role="status" data-test="not-loaded">
    {{ what }} could not be loaded. Open the page again.
  </p>
</template>
