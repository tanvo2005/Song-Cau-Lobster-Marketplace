import { BrowserRouter, Route, Routes } from 'react-router-dom'
import './App.css'
import { AuthProvider, LoginPage, RegisterPage } from './features/auth'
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
            <Route path="*" element={<NotFoundPage />} />
          </Route>
        </Routes>
      </AuthProvider>
    </BrowserRouter>
  )
}

export default App
