<script setup lang="ts">
import type { FieldDef } from '../types'

defineProps<{ field: FieldDef }>()
const model = defineModel<boolean | null>()
</script>

<template>
  <UFormField :label="field.label ?? field.name" :required="field.required" :name="field.name">
    <USelect
      v-if="field.default !== undefined"
      class="w-full"
      :items="[
        { label: field.default ? 'Default: Yes' : 'Default: No', value: 'unset' },
        { label: 'Yes', value: 'yes' },
        { label: 'No', value: 'no' },
      ]"
      :model-value="model == null ? 'unset' : model ? 'yes' : 'no'"
      @update:model-value="model = $event === 'unset' ? null : $event === 'yes'"
    />
    <USwitch v-else :model-value="model ?? false" @update:model-value="model = $event" />
  </UFormField>
</template>
