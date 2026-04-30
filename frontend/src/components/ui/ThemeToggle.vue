<script setup lang="ts">
import { computed, ref } from 'vue'

const key = 'sendpilot.theme'
const initial = (localStorage.getItem(key) as 'light' | 'dark' | null) ?? 'light'
const theme = ref<'light' | 'dark'>(initial)

document.documentElement.setAttribute('data-theme', theme.value)

const nextThemeLabel = computed(() => (theme.value === 'light' ? 'Dark' : 'Light'))

function toggleTheme() {
  theme.value = theme.value === 'light' ? 'dark' : 'light'
  localStorage.setItem(key, theme.value)
  document.documentElement.setAttribute('data-theme', theme.value)
}
</script>

<template>
  <button class="btn btn-ghost" type="button" @click="toggleTheme">
    {{ nextThemeLabel }} mode
  </button>
</template>

