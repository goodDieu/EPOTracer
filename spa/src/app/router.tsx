import { createBrowserRouter, type RouteObject } from 'react-router'
import { AppShell } from '@/components/layout/AppShell'
import { PageErreur } from '@/components/layout/PageErreur'
import { ErreurApplication } from '@/components/layout/ErreurApplication'
import { RequireProfil } from '@/features/auth/components/RequireProfil'
import { RedirectionEtiquette } from '@/features/laboratoire/components/stock/RedirectionEtiquette'
import { RedirectIfAuthenticated, RequireAuth } from '@/features/auth/components/RequireAuth'
import { ChangePasswordPage } from '@/features/auth/pages/ChangePasswordPage'
import { EmailConfirmedPage } from '@/features/auth/pages/EmailConfirmedPage'
import { ForgotPasswordPage } from '@/features/auth/pages/ForgotPasswordPage'
import { LoginPage } from '@/features/auth/pages/LoginPage'
import { ResetPasswordPage } from '@/features/auth/pages/ResetPasswordPage'
import { DashboardPage } from '@/features/dashboard/pages/DashboardPage'

// Les écrans moins fréquents sont chargés à la demande (fichiers JavaScript séparés).
const page = (chargement: () => Promise<{ default: React.ComponentType }>) => async () => ({ Component: (await chargement()).default })

export const routes: RouteObject[] = [
  {
    element: <RedirectIfAuthenticated />,
    children: [
      { path: '/connexion', element: <LoginPage /> },
      { path: '/mot-de-passe-oublie', element: <ForgotPasswordPage /> },
      { path: '/inscription', lazy: page(async () => ({ default: (await import('@/features/auth/pages/RegisterPage')).RegisterPage })) },
      {
        path: '/inscription-entreprise',
        lazy: page(async () => ({ default: (await import('@/features/auth/pages/RegisterCompanyPage')).RegisterCompanyPage })),
      },
    ],
  },
  { path: '/reinitialiser-mot-de-passe', element: <ResetPasswordPage /> },
  { path: '/session-expiree', element: <PageErreur type="session" pleinEcran /> },
  { path: '/maintenance', element: <PageErreur type="maintenance" pleinEcran /> },
  { path: '/hors-ligne', element: <PageErreur type="hors-ligne" pleinEcran /> },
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
            element: <RequireProfil profils={['ETUDIANT']} />,
            children: [{ path: '/equipes', lazy: page(async () => ({ default: (await import('@/features/equipes/pages/MesEquipesPage')).MesEquipesPage })) }],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} chef />,
            children: [
              {
                path: '/equipes-departement',
                lazy: page(async () => ({ default: (await import('@/features/equipes/pages/EquipesDepartementPage')).EquipesDepartementPage })),
              },
            ],
          },
          {
            path: '/sujets/nouveau',
            lazy: page(async () => ({ default: (await import('@/features/sujets/pages/SujetEditeurPage')).SujetEditeurPage })),
          },
          {
            path: '/sujets/:id/modifier',
            lazy: page(async () => ({ default: (await import('@/features/sujets/pages/SujetEditeurPage')).SujetEditeurPage })),
          },
          { path: '/sujets/:id', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/SujetDetailPage')).SujetDetailPage })) },
          {
            // Base de connaissances commune à l'école (pas pour les entreprises).
            element: <RequireProfil profils={['ETUDIANT', 'ENSEIGNANT', 'ADMINISTRATEUR', 'CSAF', 'RESPONSABLE_LABORATOIRE']} />,
            children: [
              { path: '/projets-anterieurs', lazy: page(() => import('@/features/anterieurs/pages/BaseConnaissancesPage')) },
              { path: '/projets-anterieurs/archives/:id', lazy: page(() => import('@/features/anterieurs/pages/ArchiveFichePage')) },
            ],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} chef />,
            children: [
              { path: '/projets-anterieurs/gestion', lazy: page(() => import('@/features/anterieurs/pages/GestionArchivesPage')) },
              { path: '/projets-anterieurs/archives/nouveau', lazy: page(() => import('@/features/anterieurs/pages/ArchiveFormPage')) },
              { path: '/projets-anterieurs/archives/:id/modifier', lazy: page(() => import('@/features/anterieurs/pages/ArchiveFormPage')) },
            ],
          },
          {
            element: <RequireProfil profils={['ETUDIANT']} />,
            children: [
              { path: '/sujets', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).CataloguePage })) },
              { path: '/idees', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).MesIdeesPage })) },
            ],
          },
          {
            element: <RequireProfil profils={['ENSEIGNANT']} />,
            children: [
              { path: '/mes-sujets', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).MesSujetsPage })) },
              { path: '/sujets-departement', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).SujetsDepartementPage })) },
              { path: '/equipes-encadrees', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ProjetsPages')).EquipesEncadreesPage })) },
            ],
          },
          {
            element: <RequireProfil profils={[]} chef />,
            children: [{ path: '/validation-sujets', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).ValidationSujetsPage })) }],
          },
          {
            element: <RequireProfil profils={['ENTREPRISE']} />,
            children: [{ path: '/propositions', lazy: page(async () => ({ default: (await import('@/features/sujets/pages/ListeSujetsPage')).PropositionsEntreprisePage })) }],
          },
          { path: '/projets/:id', lazy: page(() => import('@/features/suivi/pages/ProjetPage')) },
          {
            element: <RequireProfil profils={['ETUDIANT', 'ENSEIGNANT']} />,
            children: [
              { path: '/reunions', lazy: page(() => import('@/features/suivi/pages/ReunionsPage')) },
              { path: '/soutenances', lazy: page(() => import('@/features/suivi/pages/SoutenancesPage')) },
            ],
          },
          {
            element: <RequireProfil profils={['ENSEIGNANT']} />,
            children: [{ path: '/rapports', lazy: page(() => import('@/features/suivi/pages/RapportsPage')) }],
          },
          {
            element: <RequireProfil profils={[]} chef />,
            children: [
              { path: '/echeances', lazy: page(() => import('@/features/suivi/pages/EcheancesPage')) },
              { path: '/departement', lazy: page(() => import('@/features/departement/DepartementPage')) },
            ],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} chef />,
            children: [{ path: '/signalements', lazy: page(() => import('@/features/suivi/pages/SignalementsPage')) }],
          },
          {
            element: <RequireProfil profils={['ETUDIANT', 'CSAF']} />,
            children: [{ path: '/listes-achat', lazy: page(async () => ({ default: (await import('@/features/achats/pages/CsafPages')).ListesAchatPage })) }],
          },
          {
            element: <RequireProfil profils={['ETUDIANT']} />,
            children: [{ path: '/materiel', lazy: page(async () => ({ default: (await import('@/features/achats/pages/MesAchatsPage')).MonMaterielPage })) }],
          },
          {
            element: <RequireProfil profils={['CSAF']} />,
            children: [
              { path: '/budgets', lazy: page(async () => ({ default: (await import('@/features/achats/pages/CsafPages')).BudgetsPage })) },
              { path: '/rapports-approvisionnement', lazy: page(async () => ({ default: (await import('@/features/achats/pages/CsafPages')).RapportsApprovisionnementPage })) },
            ],
          },
          {
            element: <RequireProfil profils={[]} chef />,
            children: [{ path: '/depenses-departement', lazy: page(async () => ({ default: (await import('@/features/achats/pages/CsafPages')).DepensesDepartementPage })) }],
          },
          {
            element: <RequireProfil profils={['ENSEIGNANT']} />,
            children: [{ path: '/materiel-emprunte', lazy: page(async () => ({ default: (await import('@/features/laboratoire/pages/LaboratoirePages')).MaterielEmpruntePage })) }],
          },
          {
            element: <RequireProfil profils={['RESPONSABLE_LABORATOIRE', 'ADMINISTRATEUR']} />,
            children: [
              { path: '/inventaire', lazy: page(async () => ({ default: (await import('@/features/laboratoire/pages/LaboratoirePages')).InventairePage })) },
              // Adresse encodée dans le QR code des étiquettes : ouvre la fiche du composant.
              { path: '/etiquette/:identifiant', element: <RedirectionEtiquette /> },
              { path: '/approvisionnements', lazy: page(async () => ({ default: (await import('@/features/laboratoire/pages/LaboratoirePages')).ApprovisionnementsPage })) },
              { path: '/remises', lazy: page(async () => ({ default: (await import('@/features/laboratoire/pages/LaboratoirePages')).RemisesPage })) },
            ],
          },
          {
            element: <RequireProfil profils={['ENTREPRISE']} />,
            children: [
              { path: '/projets-disponibles', lazy: page(async () => ({ default: (await import('@/features/entreprises/pages/EntreprisePages')).ProjetsDisponiblesPage })) },
              { path: '/projets-suivis', lazy: page(async () => ({ default: (await import('@/features/entreprises/pages/EntreprisePages')).ProjetsSuivisPage })) },
              { path: '/documents-partages', lazy: page(async () => ({ default: (await import('@/features/entreprises/pages/EntreprisePages')).DocumentsPartagesPage })) },
            ],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} chef />,
            children: [{ path: '/parrainages', lazy: page(() => import('@/features/entreprises/pages/ParrainagesPage')) }],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} />,
            children: [{ path: '/grilles-evaluation', lazy: page(() => import('@/features/entreprises/pages/GrillesPage')) }],
          },
          { path: '/exports', lazy: page(() => import('@/features/rapports/RapportsPage')) },
          { path: '/securite', lazy: page(() => import('@/features/compte/SecuritePage')) },
          { path: '/preferences', lazy: page(() => import('@/features/compte/PreferencesPage')) },
          { path: '/profil', lazy: page(async () => ({ default: (await import('@/features/profil/ProfilPage')).ProfilPage })) },
          { path: '/notifications', lazy: page(async () => ({ default: (await import('@/features/notifications/NotificationsPage')).NotificationsPage })) },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} />,
            children: [
              { path: '/utilisateurs', lazy: page(async () => ({ default: (await import('@/features/admin/pages/UtilisateursPage')).UtilisateursPage })) },
              { path: '/liste-officielle', lazy: page(async () => ({ default: (await import('@/features/admin/pages/ListeOfficiellePage')).ListeOfficiellePage })) },
              { path: '/organisation', lazy: page(async () => ({ default: (await import('@/features/admin/pages/OrganisationPage')).OrganisationPage })) },
              { path: '/etablissement', lazy: page(async () => ({ default: (await import('@/features/admin/pages/EtablissementPage')).EtablissementPage })) },
              { path: '/journal-audit', lazy: page(async () => ({ default: (await import('@/features/admin/pages/JournalAuditPage')).JournalAuditPage })) },
            ],
          },
          {
            element: <RequireProfil profils={['ADMINISTRATEUR']} chef />,
            children: [
              {
                path: '/demandes-entreprises',
                lazy: page(async () => ({ default: (await import('@/features/entreprises/DemandesEntreprisesPage')).DemandesEntreprisesPage })),
              },
            ],
          },
          { path: '*', element: <PageErreur type="introuvable" /> },
        ],
      },
    ],
  },
  { path: '*', element: <PageErreur type="introuvable" pleinEcran /> },
]

export const creerRouter = () => createBrowserRouter([{ errorElement: <ErreurApplication />, children: routes }])
