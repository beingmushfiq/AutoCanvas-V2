import { Navigate, type RouteObject } from 'react-router'
import { HomePage } from '../features/home/HomePage.tsx'
import { ModulePlaceholderPage } from '../features/placeholder/ModulePlaceholderPage.tsx'
import { allModules, DEFAULT_LANDING_PATH } from './navigation.ts'
import { NotFoundPage } from './pages/NotFoundPage.tsx'
import { RouteErrorPage } from './pages/RouteErrorPage.tsx'
import { AppShell } from './shell/AppShell.tsx'

export const routes: RouteObject[] = [
  {
    element: <AppShell />,
    errorElement: <RouteErrorPage />,
    children: [
      {
        errorElement: <RouteErrorPage />,
        children: [
          { index: true, element: <Navigate to={DEFAULT_LANDING_PATH} replace /> },
          { path: 'home', element: <HomePage /> },
          ...allModules
            .filter((module) => module.plannedStage !== null)
            .map((module) => ({
              path: module.path.slice(1),
              element: <ModulePlaceholderPage module={module} />,
            })),
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
]
