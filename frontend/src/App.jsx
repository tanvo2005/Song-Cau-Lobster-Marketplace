import { BrowserRouter, Route, Routes } from 'react-router-dom'
import './App.css'
import { ROLE_CODES } from './constants/auth'
import { AuthProvider, LoginPage, ProtectedRoute, RegisterPage } from './features/auth'
import { RoleDashboardPage } from './features/dashboard'
import { FarmProfilePage, RaftManagementPage, VerificationPage } from './features/farm'
import { ProfilePage } from './features/profile'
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
            <Route path="dang-nhap" element={<LoginPage />} />
            <Route path="dang-ky" element={<RegisterPage />} />
            <Route path="khong-co-quyen" element={<ForbiddenPage />} />

            <Route element={<ProtectedRoute />}>
              <Route path="ho-so" element={<ProfilePage />} />
            </Route>

            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.FARMER]} />}>
              <Route path="ho-nuoi" element={<RoleDashboardPage roleCode={ROLE_CODES.FARMER} />} />
              <Route path="ho-nuoi/ho-so-ho-nuoi" element={<FarmProfilePage />} />
              <Route path="ho-nuoi/be-nuoi" element={<RaftManagementPage />} />
              <Route path="ho-nuoi/xac-minh" element={<VerificationPage />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.TRADER]} />}>
              <Route path="thuong-lai" element={<RoleDashboardPage roleCode={ROLE_CODES.TRADER} />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.CUSTOMER]} />}>
              <Route path="khach-hang" element={<RoleDashboardPage roleCode={ROLE_CODES.CUSTOMER} />} />
            </Route>
            <Route element={<ProtectedRoute allowedRoles={[ROLE_CODES.ADMIN]} />}>
              <Route path="quan-tri" element={<RoleDashboardPage roleCode={ROLE_CODES.ADMIN} />} />
            </Route>

            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
