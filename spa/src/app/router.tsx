import { createBrowserRouter, type RouteObject } from 'react-router'
import { AppShell } from '@/components/layout/AppShell'
import { ComingSoonPage } from '@/components/layout/ComingSoonPage'
import { NotFoundPage } from '@/components/layout/NotFoundPage'
import { RedirectIfAuthenticated, RequireAuth } from '@/features/auth/components/RequireAuth'
import { ChangePasswordPage } from '@/features/auth/pages/ChangePasswordPage'
import { EmailConfirmedPage } from '@/features/auth/pages/EmailConfirmedPage'
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage'
import { LoginPage } from '@/features/auth/pages/LoginPage'
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage'
import { DashboardPage } from '@/features/dashboard/pages/DashboardPage'

export const routes: RouteObject[] = [
  {
    element: <RedirectIfAuthenticated />,
    children: [
      { path: '/connexion', element: <LoginPage /> },
      { path: '/mot-de-passe-oublie', element: <ForgotPasswordPage /> },
    ],
  },
  { path: '/reinitialiser-mot-de-passe', element: <ResetPasswordPage /> },
  { path: '/email-confirme', element: <EmailConfirmedPage /> },
  {
    element: <RequireAuth />,
    children: [
      { path: '/changer-mot-de-passe', element: <ChangePasswordPage /> },
      {
        element: <AppShell />,
        children: [
          { index: true, path: '/', element: <DashboardPage /> },
          {
            path: '/:rubrique',
            element: <ComingSoonPage />,
          },
        ],
      },
    ],
  },
  { path: '*', element: <NotFoundPage /> },
]

export const creerRouter = () => createBrowserRouter(routes)
