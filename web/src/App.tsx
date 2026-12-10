import { Navigate, Route, Routes } from 'react-router-dom'
import { ProtectedRoute } from './components/ProtectedRoute'
import { DashboardPage } from './pages/DashboardPage'
import { DevicesPage } from './pages/DevicesPage'
import { FolderHistoryPage } from './pages/FolderHistoryPage'
import { LoginPage } from './pages/LoginPage'
import { PaymentsPage } from './pages/PaymentsPage'
import { PlansPage } from './pages/PlansPage'
import { RegisterPage } from './pages/RegisterPage'
import { RestoresPage } from './pages/RestoresPage'
import { SettingsPage } from './pages/SettingsPage'
import { StoragePage } from './pages/StoragePage'
import { SubscriptionPage } from './pages/SubscriptionPage'
import { TallyHistoryPage } from './pages/TallyHistoryPage'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/register" element={<RegisterPage />} />
      <Route element={<ProtectedRoute />}>
        <Route path="/dashboard" element={<DashboardPage />} />
        <Route path="/plans" element={<PlansPage />} />
        <Route path="/subscription" element={<SubscriptionPage />} />
        <Route path="/payments" element={<PaymentsPage />} />
        <Route path="/devices" element={<DevicesPage />} />
        <Route path="/tally-history" element={<TallyHistoryPage />} />
        <Route path="/folder-history" element={<FolderHistoryPage />} />
        <Route path="/restores" element={<RestoresPage />} />
        <Route path="/storage" element={<StoragePage />} />
        <Route path="/settings" element={<SettingsPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/dashboard" replace />} />
    </Routes>
  )
}
