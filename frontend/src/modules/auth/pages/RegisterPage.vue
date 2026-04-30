<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../../store/auth'

const auth = useAuthStore()
const router = useRouter()
const error = ref('')

const form = reactive({
  name: '',
  accountName: '',
  email: '',
  password: '',
})

async function submit() {
  error.value = ''
  try {
    await auth.register(form.name, form.email, form.password, form.accountName)
    await router.push({ name: 'admin-dashboard' })
  } catch {
    error.value = 'Registration failed. Please review your details and retry.'
  }
}
</script>

<template>
  <div class="auth-form">
    <h1>Launch your workspace</h1>
    <p class="muted">Create an account and start sending through Amazon SES.</p>

    <form @submit.prevent="submit">
      <label>Your name</label>
      <input v-model.trim="form.name" type="text" required />

      <label>Workspace name</label>
      <input v-model.trim="form.accountName" type="text" required />

      <label>Email</label>
      <input v-model.trim="form.email" type="email" required />

      <label>Password</label>
      <input v-model="form.password" type="password" required minlength="8" />

      <p v-if="error" class="error-text">{{ error }}</p>

      <button class="btn btn-primary" type="submit" :disabled="auth.loading">
        {{ auth.loading ? 'Creating workspace...' : 'Create workspace' }}
      </button>
    </form>

    <p class="switch-link">
      Already have access?
      <router-link :to="{ name: 'login' }">Sign in</router-link>
    </p>
  </div>
</template>

