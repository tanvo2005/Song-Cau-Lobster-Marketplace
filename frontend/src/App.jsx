import { BrowserRouter, Route, Routes } from 'react-router-dom'
import './App.css'
import { ROLE_CODES } from './constants/auth'
import {
  AdminCatalogPage,
  AdminDashboardPage,
  AdminListingModerationPage,
  AdminTransactionsPage,
  AdminUsersPage,
  AdminVerificationQueuePage,
} from './features/admin'
import { AuthProvider, LoginPage, ProtectedRoute, RegisterPage } from './features/auth'
import { CustomerPurchaseRequestsPage, FarmerPurchaseRequestsPage } from './features/b2c'
import { NotificationsPage } from './features/notifications'
import { RoleDashboardPage } from './features/dashboard'
import { FarmingAreaMapPage, PublicSupplyDetailPage, PublicSupplyListPage } from './features/discovery'
import { FarmProfilePage, RaftManagementPage, VerificationPage } from './features/farm'
import { OrderDetailPage, OrderListPage } from './features/order'
import { ProfilePage } from './features/profile'
import { FarmerRfqListPage, RfqDetailPage, TraderRfqListPage } from './features/rfq'
import { SupplyListingEditorPage, SupplyListingListPage } from './features/supply'
import ForbiddenPage from './pages/ForbiddenPage'
import HomePage from './pages/HomePage'
import NotFoundPage from './pages/NotFoundPage'
import SiteLayout from './components/SiteLayout'

function App() {
  return (
    <BrowserRouter>
      <AuthProvider>
        <Routes>
          <Route element={<SiteLayout />}>
            <Route index element={<HomePage />} />
            <Route path="nguon-cung" element={<PublicSupplyListPage />} />
            <Route path="nguon-cung/:id" element={<PublicSupplyDetailPage />} />
            <Route path="ban-do" element={<FarmingAreaMapPage />} />
            <Route path="dang-nhap" element={<LoginPage />} />
            <Route path="dang-ky" element={<RegisterPage />} />
            <Route path="khong-co-quyen" element={<ForbiddenPage />} />

            <Route element={<ProtectedRoute />}>
              <Route path="ho-so" element={<ProfilePage />} />
              <Route path="thong-bao" element={<NotificationsPage />} />
            </Route>

            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="ho-nuoi" element={<RoleDashboardPage roleCode={ROLE_CODES.FARMER} />} />
              <Route path="ho-nuoi/ho-so-ho-nuoi" element={<FarmProfilePage />} />
              <Route path="ho-nuoi/be-nuoi" element={<RaftManagementPage />} />
              <Route path="ho-nuoi/xac-minh" element={<VerificationPage />} />
              <Route path="ho-nuoi/nguon-cung" element={<SupplyListingListPage />} />
              <Route path="ho-nuoi/nguon-cung/tao-moi" element={<SupplyListingEditorPage mode="create" />} />
              <Route path="ho-nuoi/nguon-cung/:id/chinh-sua" element={<SupplyListingEditorPage mode="edit" />} />
              <Route path="ho-nuoi/rfq" element={<FarmerRfqListPage />} />
              <Route path="ho-nuoi/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.FARMER} />} />
              <Route path="ho-nuoi/don-hang" element={<OrderListPage roleContext={ROLE_CODES.FARMER} />} />
              <Route path="ho-nuoi/don-hang/:id" element={<OrderDetailPage roleContext={ROLE_CODES.FARMER} />} />
              <Route path="ho-nuoi/yeu-cau-mua" element={<FarmerPurchaseRequestsPage />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.TRADER]} />}>
              <Route path="thuong-lai" element={<RoleDashboardPage roleCode={ROLE_CODES.TRADER} />} />
              <Route path="thuong-lai/rfq" element={<TraderRfqListPage />} />
              <Route path="thuong-lai/rfq/:id" element={<RfqDetailPage roleContext={ROLE_CODES.TRADER} />} />
              <Route path="thuong-lai/don-hang" element={<OrderListPage roleContext={ROLE_CODES.TRADER} />} />
              <Route path="thuong-lai/don-hang/:id" element={<OrderDetailPage roleContext={ROLE_CODES.TRADER} />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.CUSTOMER]} />}>
              <Route path="khach-hang" element={<RoleDashboardPage roleCode={ROLE_CODES.CUSTOMER} />} />
              <Route path="khach-hang/yeu-cau-mua" element={<CustomerPurchaseRequestsPage />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
              <Route path="quan-tri" element={<RoleDashboardPage roleCode={ROLE_CODES.ADMIN} />} />
              <Route path="admin" element={<AdminDashboardPage />} />
              <Route path="admin/xac-minh" element={<AdminVerificationQueuePage />} />
              <Route path="admin/kiem-duyet-tin" element={<AdminListingModerationPage />} />
              <Route path="admin/nguoi-dung" element={<AdminUsersPage />} />
              <Route path="admin/danh-muc" element={<AdminCatalogPage />} />
              <Route path="admin/giao-dich" element={<AdminTransactionsPage />} />
            </Route>

            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
