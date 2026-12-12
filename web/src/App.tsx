import { Navigate, Route, Routes } from 'react-router-dom'
import { AdminGuard } from './components/AdminGuard'
import { ProtectedRoute } from './components/ProtectedRoute'
import { AdminAuditPage } from './pages/admin/AdminAuditPage'
import { AdminCustomersPage } from './pages/admin/AdminCustomersPage'
import { AdminDevicesPage } from './pages/admin/AdminDevicesPage'
import { AdminFailedJobsPage } from './pages/admin/AdminFailedJobsPage'
import { AdminOverviewPage } from './pages/admin/AdminOverviewPage'
import { AdminPlansPage } from './pages/admin/AdminPlansPage'
import { AdminRetentionPage } from './pages/admin/AdminRetentionPage'
import { AdminSubscriptionsPage } from './pages/admin/AdminSubscriptionsPage'
import { BackupSchedulesPage } from './pages/BackupSchedulesPage'
import { AcceptInvitationPage } from './pages/AcceptInvitationPage'
import { DashboardPage } from './pages/DashboardPage'
import { ForgotPasswordPage } from './pages/ForgotPasswordPage'
import { DevicesPage } from './pages/DevicesPage'
import { FolderConfigsPage } from './pages/FolderConfigsPage'
import { FolderHistoryPage } from './pages/FolderHistoryPage'
import { LoginPage } from './pages/LoginPage'
import { PaymentsPage } from './pages/PaymentsPage'
import { PlansPage } from './pages/PlansPage'
import { RegisterPage } from './pages/RegisterPage'
import { ResetPasswordPage } from './pages/ResetPasswordPage'
import { RestoresPage } from './pages/RestoresPage'
import { SettingsPage } from './pages/SettingsPage'
import { StoragePage } from './pages/StoragePage'
import { SubscriptionPage } from './pages/SubscriptionPage'
import { SyncConflictsPage } from './pages/SyncConflictsPage'
import { VerifyEmailPage } from './pages/VerifyEmailPage'
import { TallyHistoryPage } from './pages/TallyHistoryPage'

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route path="/register" element={<RegisterPage />} />
      <Route path="/forgot-password" element={<ForgotPasswordPage />} />
      <Route path="/reset-password" element={<ResetPasswordPage />} />
      <Route path="/verify-email" element={<VerifyEmailPage />} />
      <Route path="/invitations/:token" element={<AcceptInvitationPage />} />
      <Route element={<ProtectedRoute />}>
        <Route path="/dashboard" element={<DashboardPage />} />
        <Route path="/plans" element={<PlansPage />} />
        <Route path="/subscription" element={<SubscriptionPage />} />
        <Route path="/payments" element={<PaymentsPage />} />
        <Route path="/devices" element={<DevicesPage />} />
        <Route path="/tally-history" element={<TallyHistoryPage />} />
        <Route path="/schedules" element={<BackupSchedulesPage />} />
        <Route path="/folders" element={<FolderConfigsPage />} />
        <Route path="/folder-history" element={<FolderHistoryPage />} />
        <Route path="/restores" element={<RestoresPage />} />
        <Route path="/sync-conflicts" element={<SyncConflictsPage />} />
        <Route path="/storage" element={<StoragePage />} />
        <Route path="/settings" element={<SettingsPage />} />
      </Route>
      <Route path="/admin" element={<AdminGuard />}>
        <Route index element={<AdminOverviewPage />} />
        <Route path="customers" element={<AdminCustomersPage />} />
        <Route path="subscriptions" element={<AdminSubscriptionsPage />} />
        <Route path="plans" element={<AdminPlansPage />} />
        <Route path="devices" element={<AdminDevicesPage />} />
        <Route path="failed-jobs" element={<AdminFailedJobsPage />} />
        <Route path="audit" element={<AdminAuditPage />} />
        <Route path="retention" element={<AdminRetentionPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/dashboard" replace />} />
    </Routes>
  )
}
