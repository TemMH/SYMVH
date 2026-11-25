import { createRouter, createWebHistory } from 'vue-router'
import CatalogView from './views/CatalogView.vue'
import WatchView from './views/WatchView.vue'
import ShortsView from './views/ShortsView.vue'
import AuthView from './views/AuthView.vue'
import UploadView from './views/UploadView.vue'
import ProfileView from './views/ProfileView.vue'
import MyVideosView from './views/MyVideosView.vue'
import StudioView from './views/StudioView.vue'
import ModerationView from './views/ModerationView.vue'
import SettingsView from './views/SettingsView.vue'
import SearchView from './views/SearchView.vue'
import SubscriptionFeedView from './views/SubscriptionFeedView.vue'
import FriendsView from './views/FriendsView.vue'

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'catalog', component: CatalogView },
        { path: '/video/:id', name: 'watch', component: WatchView },
        { path: '/shorts', name: 'shorts', component: ShortsView },
        { path: '/login', name: 'login', component: AuthView },
        { path: '/register', name: 'register', component: AuthView },
        { path: '/forgot-password', name: 'forgot-password', component: AuthView },
        { path: '/reset-password', name: 'reset-password', component: AuthView },
        { path: '/upload', name: 'upload', component: UploadView },
        { path: '/studio', name: 'studio', component: StudioView },
        { path: '/studio/videos', name: 'my-videos', component: MyVideosView },
        { path: '/moderation', name: 'moderation', component: ModerationView },
        { path: '/settings', name: 'settings', component: SettingsView },
        { path: '/search', name: 'search', component: SearchView },
        { path: '/subscriptions', name: 'subscriptions', component: SubscriptionFeedView },
        { path: '/friends', name: 'friends', component: FriendsView },
        { path: '/users/:id', name: 'profile', component: ProfileView },
        { path: '/:pathMatch(.*)*', redirect: '/' },
    ],
    scrollBehavior: () => ({ top: 0 }),
})
