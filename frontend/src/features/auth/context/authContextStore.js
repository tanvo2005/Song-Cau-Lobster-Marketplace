import { createContext } from 'react'

/**
 * @typedef {Object} AuthContextValue
 * @property {import('../api/authApi').AuthUser | null} user
 * @property {import('../api/authApi').TraderProfile | null} traderProfile
 * @property {string} status
 * @property {boolean} isAuthenticated
 * @property {boolean} isLoading
 * @property {string | null} authNotice
 * @property {string | null} forbiddenMessage
 * @property {(session: { user: import('../api/authApi').AuthUser, token?: string | null, traderProfile?: import('../api/authApi').TraderProfile | null }) => void} setSession
 * @property {() => Promise<import('../api/authApi').CurrentProfileResult | null>} refreshUser
 * @property {() => void} clearSession
 * @property {() => Promise<void>} logout
 * @property {() => void} clearAuthNotice
 * @property {() => void} clearForbiddenMessage
 */

/** @type {import('react').Context<AuthContextValue | null>} */
export const AuthContext = createContext(null)
