import { createRouter, createWebHistory } from 'vue-router'
import AdminLayout from '../layouts/AdminLayout.vue'
import AuthLayout from '../layouts/AuthLayout.vue'
import ClientLayout from '../layouts/ClientLayout.vue'
import LoginPage from '../modules/auth/pages/LoginPage.vue'
import RegisterPage from '../modules/auth/pages/RegisterPage.vue'
import CampaignEditorPage from '../modules/campaigns/pages/CampaignEditorPage.vue'
import CampaignListPage from '../modules/campaigns/pages/CampaignListPage.vue'
import AdminDashboardPage from '../modules/dashboard/pages/AdminDashboardPage.vue'
import AdminBrandingPage from '../modules/dashboard/pages/AdminBrandingPage.vue'
import ClientActivityPage from '../modules/dashboard/pages/ClientActivityPage.vue'
import ClientApiKeysPage from '../modules/dashboard/pages/ClientApiKeysPage.vue'
import ClientDashboardPage from '../modules/dashboard/pages/ClientDashboardPage.vue'
import ClientDomainsPage from '../modules/dashboard/pages/ClientDomainsPage.vue'
import NotFoundPage from '../modules/dashboard/pages/NotFoundPage.vue'
import RecipientManagementPage from '../modules/recipients/pages/RecipientManagementPage.vue'
import SubscriberManagementPage from '../modules/subscribers/pages/SubscriberManagementPage.vue'
import TemplateEditorPage from '../modules/templates/pages/TemplateEditorPage.vue'
import TemplateListPage from '../modules/templates/pages/TemplateListPage.vue'
import { useAuthStore } from '../store/auth'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    {
      path: '/auth',
      component: AuthLayout,
      children: [
        { path: 'login', name: 'login', component: LoginPage, meta: { guestOnly: true } },
        { path: 'register', name: 'register', component: RegisterPage, meta: { guestOnly: true } },
      ],
    },
    {
      path: '/admin',
      component: AdminLayout,
      meta: { requiresAuth: true, roles: ['super_admin', 'admin'] },
      children: [
        { path: '', name: 'admin-dashboard', component: AdminDashboardPage },
        { path: 'branding', name: 'admin-branding', component: AdminBrandingPage },
      ],
    },
    {
      path: '/',
      component: ClientLayout,
      meta: { requiresAuth: true },
      children: [
        { path: '', name: 'client-dashboard', component: ClientDashboardPage },
        { path: 'campaigns', name: 'campaign-list', component: CampaignListPage },
        { path: 'campaigns/new', name: 'campaign-create', component: CampaignEditorPage },
        { path: 'campaigns/:campaignId', name: 'campaign-detail', component: CampaignEditorPage },
        { path: 'templates', name: 'template-list', component: TemplateListPage },
        { path: 'templates/new', name: 'template-create', component: TemplateEditorPage },
        { path: 'templates/:templateId', name: 'template-detail', component: TemplateEditorPage },
        { path: 'recipients', name: 'recipient-management', component: RecipientManagementPage },
        { path: 'subscribers', name: 'subscriber-management', component: SubscriberManagementPage },
        { path: 'domains', name: 'client-domains', component: ClientDomainsPage },
        { path: 'api-keys', name: 'client-api-keys', component: ClientApiKeysPage },
        { path: 'activity', name: 'client-activity', component: ClientActivityPage },
      ],
    },
    {
      path: '/:pathMatch(.*)*',
      name: 'not-found',
      component: NotFoundPage,
    },
  ],
})

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.token && !auth.user) {
    await auth.fetchMe()
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    if (auth.role === 'super_admin' || auth.role === 'admin') {
      return { name: 'admin-dashboard' }
    }
    return { name: 'client-dashboard' }
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login' }
  }

  const allowedRoles = (to.meta.roles as string[] | undefined) ?? []
  if (allowedRoles.length > 0 && auth.role && !allowedRoles.includes(auth.role)) {
    return { name: 'client-dashboard' }
  }

  return true
})
