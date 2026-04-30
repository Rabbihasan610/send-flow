<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useAuthStore } from '../store/auth'
import ThemeToggle from '../components/ui/ThemeToggle.vue'

const router = useRouter()
const auth = useAuthStore()

async function onLogout() {
  await auth.logout()
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="dashboard-shell">
    <aside class="sidebar">
      <h1 class="brand-wordmark">SendPilot</h1>
      <p class="sidebar-meta">Admin Control</p>
      <nav class="sidebar-nav">
        <router-link to="/admin">Overview</router-link>
        <router-link to="/admin/branding">Branding</router-link>
      </nav>
    </aside>

    <main class="dashboard-main">
      <header class="dashboard-header">
        <div>
          <h2>Admin Dashboard</h2>
          <p>{{ auth.account?.name }}</p>
        </div>
        <div class="header-actions">
          <ThemeToggle />
          <button class="btn btn-ghost" type="button" @click="onLogout">Logout</button>
        </div>
      </header>

      <section class="dashboard-content">
        <router-view />
      </section>
    </main>
  </div>
</template>
