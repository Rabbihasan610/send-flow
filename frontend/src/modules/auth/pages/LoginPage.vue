<script setup lang="ts">
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../../store/auth'

const auth = useAuthStore()
const router = useRouter()
const error = ref('')

const form = reactive({
  email: '',
  password: '',
})

async function submit() {
  error.value = ''
  try {
    await auth.login(form.email, form.password)
    if (auth.role === 'super_admin' || auth.role === 'admin') {
      await router.push({ name: 'admin-dashboard' })
      return
    }
    await router.push({ name: 'client-dashboard' })
  } catch {
    error.value = 'Could not sign in. Check your credentials and try again.'
  }
}
</script>

<template>
  <div class="auth-form">
    <h1>Sign in to SendPilot</h1>
    <p class="muted">Manage campaigns, templates, and sending health.</p>

    <form @submit.prevent="submit">
      <label>Email</label>
      <input v-model.trim="form.email" type="email" required />

      <label>Password</label>
      <input v-model="form.password" type="password" required minlength="8" />

      <p v-if="error" class="error-text">{{ error }}</p>

      <button class="btn btn-primary" type="submit" :disabled="auth.loading">
        {{ auth.loading ? 'Signing in...' : 'Sign in' }}
      </button>
    </form>

    <p class="switch-link">
      New workspace?
      <router-link :to="{ name: 'register' }">Create an account</router-link>
    </p>
  </div>
</template>

