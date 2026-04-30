import { createPinia } from 'pinia'
import { createApp } from 'vue'
import App from './App.vue'
import { router } from './app/router'
import './styles/tokens.css'
import './styles/light.css'
import './styles/dark.css'
import './styles/components.css'

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.mount('#app')
