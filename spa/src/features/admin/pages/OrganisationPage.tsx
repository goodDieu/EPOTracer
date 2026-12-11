import { useState } from 'react'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Building, Building2, CalendarCheck, CalendarDays, CalendarX, Crown, FlaskConical, GraduationCap, Network, School, SlidersHorizontal, UsersRound } from 'lucide-react'
import { Badge, IconButton, PageHeader, Select, Tabs, useToast, type Onglet } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDate } from '@/lib/format'
import { adminApi } from '../api'
import { CrudSection, type ApiCrud } from '../components/CrudSection'
import { DesignerChefModal } from '../components/DesignerChefModal'
import { ReglesModal } from '../components/ReglesModal'
import { ResponsablesModal } from '../components/ResponsablesModal'
import { enOptions, useDepartementsOptions, useFilieresOptions, useInstitutsOptions } from '../hooks'
import type { AnneeAcademique, Classe, Departement, Filiere, Institut, Laboratoire } from '../types'

type CleOnglet = 'departements' | 'filieres' | 'classes' | 'instituts' | 'annees' | 'laboratoires'

const ONGLETS: Onglet<CleOnglet>[] = [
  { cle: 'departements', libelle: 'Départements', icone: <Building2 aria-hidden className="size-4" /> },
  { cle: 'filieres', libelle: 'Filières', icone: <Network aria-hidden className="size-4" /> },
  { cle: 'classes', libelle: 'Classes', icone: <School aria-hidden className="size-4" /> },
  { cle: 'instituts', libelle: 'Instituts', icone: <Building aria-hidden className="size-4" /> },
  { cle: 'annees', libelle: 'Années universitaires', icone: <CalendarDays aria-hidden className="size-4" /> },
  { cle: 'laboratoires', libelle: 'Laboratoires', icone: <FlaskConical aria-hidden className="size-4" /> },
]

const crud = <T,>(api: ApiCrud<T>) => api

export function OrganisationPage() {
  const [onglet, setOnglet] = useState<CleOnglet>('departements')

  return (
    <div className="mx-auto flex max-w-7xl flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Organisation"
        description="Structure de l'établissement : départements et leurs chefs, filières, classes, années universitaires et laboratoires."
        icon={<GraduationCap aria-hidden className="size-5" />}
      />
      <Tabs label="Rubriques de l'organisation" onglets={ONGLETS} actif={onglet} onChange={setOnglet} />
      <div role="tabpanel" aria-labelledby={`onglet-${onglet}`}>
        {onglet === 'departements' ? <Departements /> : null}
        {onglet === 'filieres' ? <Filieres /> : null}
        {onglet === 'classes' ? <Classes /> : null}
        {onglet === 'instituts' ? <Instituts /> : null}
        {onglet === 'annees' ? <Annees /> : null}
        {onglet === 'laboratoires' ? <Laboratoires /> : null}
      </div>
    </div>
  )
}

function Departements() {
  const instituts = useInstitutsOptions()
  const [chef, setChef] = useState<Departement | null>(null)
  const [regles, setRegles] = useState<Departement | null>(null)

  return (
    <>
      <CrudSection<Departement>
        cle="departements"
        api={crud<Departement>(adminApi.departements)}
        article={{ un: 'un département', le: 'le département' }}
        icone={<Building2 aria-hidden className="size-7" />}
        libelle={(d) => d.nom}
        valeurs={(d) => ({ nom: d.nom, code: d.code, institut_id: d.institut?.id ?? '', duree_reservation_jours: String(d.duree_reservation_jours) })}
        champs={[
          { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'ex. Génie Informatique' },
          { nom: 'code', libelle: 'Code', requis: true, placeholder: 'ex. GI', aide: 'Abréviation courte, unique.' },
          { nom: 'institut_id', libelle: 'Institut', type: 'select', options: enOptions(instituts.data) },
          { nom: 'duree_reservation_jours', libelle: 'Durée de réservation du matériel (jours)', type: 'number', placeholder: 'ex. 14' },
        ]}
        colonnes={[
          {
            cle: 'nom',
            titre: 'Département',
            rendu: (d) => (
              <div className="flex flex-col">
                <span className="font-medium">{d.nom}</span>
                <span className="text-xs text-fg-muted">
                  {d.code}
                  {d.institut ? ` · ${d.institut.nom}` : ''}
                </span>
              </div>
            ),
          },
          {
            cle: 'chef',
            titre: 'Chef de département',
            rendu: (d) =>
              d.chef ? (
                <div className="flex flex-col">
                  <span>Enseignant · {d.chef.nom_complet}</span>
                  <span className="text-xs text-fg-muted">depuis le {formatDate(d.chef.depuis)}</span>
                </div>
              ) : (
                <Badge tone="warning">À désigner</Badge>
              ),
          },
          { cle: 'compte', titre: 'Filières · classes', rendu: (d) => `${d.nombre_filieres ?? 0} · ${d.nombre_classes ?? 0}` },
          {
            cle: 'equipes',
            titre: 'Équipes (max.)',
            rendu: (d) => (d.regles ?? []).map((r) => `${r.type_projet} ${r.taille_equipe_max}`).join(' · '),
          },
        ]}
        actions={(d) => (
          <>
            <IconButton
              label={`Taille des équipes du département ${d.nom}`}
              onClick={() => {
                setRegles(d)
              }}
            >
              <SlidersHorizontal aria-hidden className="size-4" />
            </IconButton>
            <IconButton
              label={`Désigner le chef du département ${d.nom}`}
              onClick={() => {
                setChef(d)
              }}
            >
              <Crown aria-hidden className="size-4 text-warning" />
            </IconButton>
          </>
        )}
      />
      <DesignerChefModal
        departement={chef}
        onClose={() => {
          setChef(null)
        }}
      />
      <ReglesModal
        departement={regles}
        onClose={() => {
          setRegles(null)
        }}
      />
    </>
  )
}

function Filieres() {
  const departements = useDepartementsOptions()
  const [departement, setDepartement] = useState('')

  return (
    <CrudSection<Filiere>
      cle="filieres"
      api={crud<Filiere>(adminApi.filieres)}
      article={{ un: 'une filière', le: 'la filière' }}
      icone={<Network aria-hidden className="size-7" />}
      parametres={departement ? { departement_id: departement } : {}}
      filtres={<FiltreDepartement valeur={departement} onChange={setDepartement} options={enOptions(departements.data)} />}
      libelle={(f) => f.nom}
      valeurs={(f) => ({ nom: f.nom, departement_id: f.departement.id, description: f.description ?? '' })}
      champs={[
        { nom: 'departement_id', libelle: 'Département', type: 'select', requis: true, options: enOptions(departements.data) },
        { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'ex. Génie logiciel' },
        { nom: 'description', libelle: 'Description', type: 'textarea', placeholder: 'ex. Formation orientée développement logiciel' },
      ]}
      colonnes={[
        { cle: 'nom', titre: 'Filière', rendu: (f) => <span className="font-medium">{f.nom}</span> },
        { cle: 'departement', titre: 'Département', rendu: (f) => f.departement.nom },
        { cle: 'classes', titre: 'Classes', rendu: (f) => f.nombre_classes ?? 0 },
      ]}
    />
  )
}

function Classes() {
  const departements = useDepartementsOptions()
  const [departement, setDepartement] = useState('')
  const [filiere, setFiliere] = useState('')
  // Sans département choisi, toutes les filières sont proposées avec leur département.
  const filieres = useFilieresOptions(departement || undefined, true)
  const parametres: Record<string, string> = {}
  if (departement) parametres.departement_id = departement
  if (filiere) parametres.filiere_id = filiere

  return (
    <CrudSection<Classe>
      cle="classes"
      api={crud<Classe>(adminApi.classes)}
      article={{ un: 'une classe', le: 'la classe' }}
      icone={<School aria-hidden className="size-7" />}
      parametres={parametres}
      filtres={
        <>
          <FiltreDepartement
            valeur={departement}
            onChange={(v) => {
              setDepartement(v)
              setFiliere('')
            }}
            options={enOptions(departements.data)}
          />
          <div className="w-full md:max-w-xs">
            <Select
              id="filtre-org-filiere"
              label="Filière"
              placeholder="Toutes les filières"
              options={enOptions(filieres.data)}
              value={filiere}
              onChange={(e) => {
                setFiliere(e.target.value)
              }}
            />
          </div>
        </>
      }
      libelle={(c) => `${c.nom} (${c.filiere.nom})`}
      valeurs={(c) => ({ nom: c.nom, filiere_id: c.filiere.id })}
      champs={[
        {
          nom: 'filiere_id',
          libelle: 'Filière',
          type: 'select',
          requis: true,
          options: enOptions(filieres.data),
          aide: 'La classe appartient à une filière, et donc à son département. Son nom est unique dans la filière.',
        },
        { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'ex. CI1 GL' },
      ]}
      colonnes={[
        { cle: 'nom', titre: 'Classe', rendu: (c) => <span className="font-medium">{c.nom}</span> },
        { cle: 'filiere', titre: 'Filière', rendu: (c) => c.filiere.nom },
        { cle: 'departement', titre: 'Département', rendu: (c) => c.departement.nom },
      ]}
    />
  )
}

function Instituts() {
  return (
    <CrudSection<Institut>
      cle="instituts"
      api={crud<Institut>(adminApi.instituts)}
      article={{ un: 'un institut', le: "l'institut" }}
      icone={<Building aria-hidden className="size-7" />}
      libelle={(i) => i.nom}
      valeurs={(i) => ({ nom: i.nom, code: i.code, description: i.description ?? '' })}
      champs={[
        { nom: 'nom', libelle: 'Nom', requis: true, placeholder: 'Institut du Génie Informatique et Télécommunications' },
        { nom: 'code', libelle: 'Sigle', requis: true, placeholder: 'ex. IGIT' },
        { nom: 'description', libelle: 'Description', type: 'textarea', placeholder: 'ex. Missions et formations de l’institut' },
      ]}
      colonnes={[
        { cle: 'nom', titre: 'Institut', rendu: (i) => <span className="font-medium">{i.nom}</span> },
        { cle: 'code', titre: 'Sigle', rendu: (i) => i.code },
        { cle: 'departements', titre: 'Départements', rendu: (i) => i.nombre_departements ?? 0 },
      ]}
    />
  )
}

function Annees() {
  const toast = useToast()
  const client = useQueryClient()
  const transition = useMutation({
    mutationFn: ({ annee, action }: { annee: AnneeAcademique; action: 'ouvrir' | 'cloturer' }) => (action === 'ouvrir' ? adminApi.annees.ouvrir(annee.id) : adminApi.annees.cloturer(annee.id)),
    onSuccess: (a) => {
      toast.show(`Année ${a.libelle} : ${a.statut.libelle.toLowerCase()}.`, 'success')
      void client.invalidateQueries({ queryKey: ['admin'] })
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
    },
  })

  return (
    <CrudSection<AnneeAcademique>
      cle="annees"
      recherche={false}
      api={crud<AnneeAcademique>(adminApi.annees)}
      article={{ un: 'une année universitaire', le: "l'année" }}
      icone={<CalendarDays aria-hidden className="size-7" />}
      libelle={(a) => `l'année ${a.libelle}`}
      valeurs={(a) => ({ libelle: a.libelle, date_debut: a.date_debut, date_fin: a.date_fin })}
      suppressible={(a) => a.statut.code === 'PREPARATION'}
      champs={[
        { nom: 'libelle', libelle: 'Libellé', requis: true, placeholder: 'ex. 2026-2027' },
        { nom: 'date_debut', libelle: 'Début', type: 'date', requis: true },
        { nom: 'date_fin', libelle: 'Fin', type: 'date', requis: true },
      ]}
      colonnes={[
        { cle: 'libelle', titre: 'Année', rendu: (a) => <span className="font-medium">{a.libelle}</span> },
        { cle: 'periode', titre: 'Période', rendu: (a) => `${formatDate(a.date_debut)} → ${formatDate(a.date_fin)}` },
        {
          cle: 'statut',
          titre: 'Statut',
          rendu: (a) => <Badge tone={a.statut.code === 'OUVERTE' ? 'success' : a.statut.code === 'CLOTUREE' ? 'neutral' : 'info'}>{a.statut.libelle}</Badge>,
        },
      ]}
      actions={(a) =>
        a.statut.code === 'PREPARATION' ? (
          <IconButton
            label={`Ouvrir l'année ${a.libelle} (l'année en cours sera clôturée)`}
            onClick={() => {
              transition.mutate({ annee: a, action: 'ouvrir' })
            }}
          >
            <CalendarCheck aria-hidden className="size-4 text-success" />
          </IconButton>
        ) : a.statut.code === 'OUVERTE' ? (
          <IconButton
            label={`Clôturer l'année ${a.libelle}`}
            onClick={() => {
              transition.mutate({ annee: a, action: 'cloturer' })
            }}
          >
            <CalendarX aria-hidden className="size-4 text-warning" />
          </IconButton>
        ) : null
      }
    />
  )
}

function Laboratoires() {
  const [responsables, setResponsables] = useState<Laboratoire | null>(null)

  return (
    <>
      <CrudSection<Laboratoire>
        cle="laboratoires"
        api={crud<Laboratoire>(adminApi.laboratoires)}
        article={{ un: 'un laboratoire', le: 'le laboratoire' }}
        icone={<FlaskConical aria-hidden className="size-7" />}
        libelle={(l) => l.nom}
        valeurs={(l) => ({ nom: l.nom, code: l.code, description: l.description ?? '' })}
        champs={[
          { nom: 'nom', libelle: 'Nom', requis: true, placeholder: "Laboratoire d'Informatique" },
          { nom: 'code', libelle: 'Code', requis: true, placeholder: 'ex. LABINFO' },
          { nom: 'description', libelle: 'Description', type: 'textarea', placeholder: 'ex. Postes, cartes Arduino et Raspberry Pi' },
        ]}
        colonnes={[
          {
            cle: 'nom',
            titre: 'Laboratoire',
            rendu: (l) => (
              <div className="flex flex-col">
                <span className="font-medium">{l.nom}</span>
                <span className="text-xs text-fg-muted">{l.code}</span>
              </div>
            ),
          },
          {
            cle: 'responsables',
            titre: 'Responsables',
            rendu: (l) => (l.responsables.length ? l.responsables.map((r) => r.nom_complet).join(', ') : <Badge tone="warning">Aucun responsable</Badge>),
          },
        ]}
        actions={(l) => (
          <IconButton
            label={`Affecter les responsables de ${l.nom}`}
            onClick={() => {
              setResponsables(l)
            }}
          >
            <UsersRound aria-hidden className="size-4" />
          </IconButton>
        )}
      />
      <ResponsablesModal
        laboratoire={responsables}
        onClose={() => {
          setResponsables(null)
        }}
      />
    </>
  )
}

function FiltreDepartement({ valeur, onChange, options }: { valeur: string; onChange: (v: string) => void; options: { value: string; label: string }[] }) {
  return (
    <div className="w-full md:max-w-xs">
      <Select
        id="filtre-org-departement"
        label="Département"
        placeholder="Tous les départements"
        options={options}
        value={valeur}
        onChange={(e) => {
          onChange(e.target.value)
        }}
      />
    </div>
  )
}
