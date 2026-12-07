import { BrowserRouter, Route, Routes } from 'react-router-dom'
import './App.css'
import { AuthProvider } from './features/auth'
import AuthPlaceholderPage from './pages/AuthPlaceholderPage'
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
            <Route path="dang-nhap" element={<AuthPlaceholderPage mode="login" />} />
            <Route path="dang-ky" element={<AuthPlaceholderPage mode="register" />} />
            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
