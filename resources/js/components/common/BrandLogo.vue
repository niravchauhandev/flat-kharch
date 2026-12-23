<template>
  <img
    :src="variant === 'full' ? '/flat-kharch-logo.png' : '/flat-kharch-icon.png'"
    alt="Flat Kharch"
    :width="size"
    :height="size"
    class="object-contain select-none"
    v-bind="$attrs"
    draggable="false"
  />
</template>

<script setup>
defineProps({
  variant: {
    type: String,
    default: 'icon', // 'icon' | 'full'
    validator: (v) => ['icon', 'full'].includes(v),
  },
  size: {
    type: [Number, String],
    default: 40,
  },
});
</script>
