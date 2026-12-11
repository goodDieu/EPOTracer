import { useEffect, useMemo, useRef, useState } from 'react'
import { useNomFilAriane } from '@/components/layout/useNomFilAriane'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, CircleDashed, CloudCheck, Eye, FilePenLine, LoaderCircle, Save, Send } from 'lucide-react'
import { useNavigate, useParams, useSearchParams } from 'react-router'
import { Alert, Button, Card, CardBody, CardHeader, Input, Modal, PageHeader, Select, Spinner, Textarea, useToast } from '@/components/ui'
import { enOptions, useDepartementsOptions, useFilieresOptions } from '@/features/admin/hooks'
import { messageErreur } from '@/features/auth/errors'
import { useUtilisateur } from '@/features/auth/hooks'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/cn'
import { sujetsApi } from '../api'
import { FichePreview } from '../components/FichePreview'
import { ListeDynamique } from '../components/ListeDynamique'
import { erreursFiche, type ErreursFiche } from '../schema'
import { NIVEAUX, type Sujet, type ValeursFiche } from '../types'
import { SuggestionsSimilaires } from '../components/ProjetsSimilaires'

const VIDE: ValeursFiche = {
  titre: '',
  type_projet: 'PFA',
  nature: 'ACADEMIQUE',
  description: '',
  objectif_general: '',
  objectifs_specifiques: ['', ''],
  taches: ['', ''],
  mots_cles: ['', ''],
  niveau_etude: '',
  filiere_id: '',
  competences: '',
  bibliographies: ['', ''],
}

function depuisSujet(s: Sujet): ValeursFiche {
  const auMoinsDeux = (l: string[]) => (l.length >= 2 ? l : [...l, ...Array<string>(2 - l.length).fill('')])
  return {
    titre: s.titre,
    type_projet: s.type_projet.code,
    nature: s.nature.code,
    description: s.fiche.description ?? '',
    objectif_general: s.fiche.objectif_general ?? '',
    objectifs_specifiques: auMoinsDeux(s.fiche.objectifs_specifiques),
    taches: auMoinsDeux(s.fiche.taches),
    mots_cles: auMoinsDeux(s.fiche.mots_cles),
    niveau_etude: s.fiche.niveau_etude?.code ?? '',
    filiere_id: s.fiche.filiere?.id ?? '',
    competences: s.fiche.competences ?? '',
    bibliographies: auMoinsDeux(s.fiche.bibliographies),
    departement_id: s.departement.id,
  }
}

function charge(v: ValeursFiche): Partial<ValeursFiche> {
  const nettoyer = (l: string[]) => l.filter((e) => e.trim() !== '')
  return {
    ...v,
    objectifs_specifiques: nettoyer(v.objectifs_specifiques),
    taches: nettoyer(v.taches),
    mots_cles: nettoyer(v.mots_cles),
    bibliographies: nettoyer(v.bibliographies),
    filiere_id: v.filiere_id || undefined,
    niveau_etude: v.niveau_etude || undefined,
  }
}

const RUBRIQUES: { cle: keyof ErreursFiche; libelle: string }[] = [
  { cle: 'titre', libelle: 'Titre du projet' },
  { cle: 'description', libelle: 'Description du projet' },
  { cle: 'objectif_general', libelle: 'Objectif général' },
  { cle: 'objectifs_specifiques', libelle: 'Objectifs spécifiques' },
  { cle: 'taches', libelle: 'Tâches à réaliser' },
  { cle: 'mots_cles', libelle: 'Mots clés' },
  { cle: 'niveau_etude', libelle: "Niveau d'étude requis" },
  { cle: 'bibliographies', libelle: 'Bibliographies' },
]

/**
 * Éditeur de fiche de projet (enseignant, entreprise, idée d'équipe) : rubriques dans l'ordre du modèle,
 * listes dynamiques, sauvegarde automatique du brouillon, aperçu fidèle puis soumission.
 */
export function SujetEditeurPage() {
  const { id: idParam } = useParams()
  const [params] = useSearchParams()
  const sujet = useQuery({ queryKey: ['sujets', idParam], queryFn: () => sujetsApi.lire(idParam ?? ''), enabled: Boolean(idParam) })
  useNomFilAriane(sujet.data?.titre ?? undefined, idParam ? `/sujets/${idParam}` : undefined)

  if (idParam && sujet.isPending) return <Spinner label="Chargement de la fiche…" />
  if (idParam && !sujet.data) return <Alert tone="danger">Cette fiche est introuvable.</Alert>

  return <Editeur key={idParam ?? 'nouveau'} sujet={sujet.data ?? null} source={params.get('source')} />
}

function Editeur({ sujet: initial, source }: { sujet: Sujet | null; source: string | null }) {
  const moi = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const navigate = useNavigate()
  const [sujet, setSujet] = useState<Sujet | null>(initial)
  const [valeurs, setValeurs] = useState<ValeursFiche>(() => (initial ? depuisSujet(initial) : { ...VIDE, ...(moi.type_profil.code === 'ENTREPRISE' ? { nature: 'ENTREPRISE' as const } : {}) }))
  const [enregistreLe, setEnregistreLe] = useState<Date | null>(null)
  const [erreursServeur, setErreursServeur] = useState<Record<string, string>>({})
  const [apercu, setApercu] = useState(false)
  const dernierEnvoi = useRef(JSON.stringify(charge(valeurs)))
  const departements = useDepartementsOptions()
  const filieres = useFilieresOptions(valeurs.departement_id ?? sujet?.departement.id)

  const brouillon = !sujet || sujet.statut.code === 'BROUILLON'
  const estEtudiant = moi.type_profil.code === 'ETUDIANT'
  const estEntreprise = moi.type_profil.code === 'ENTREPRISE'
  const bibliographieFacultative = estEntreprise || sujet?.origine.code === 'ENTREPRISE'
  const erreurs = useMemo(() => erreursFiche(valeurs, { bibliographieFacultative }), [valeurs, bibliographieFacultative])
  const complete = Object.keys(erreurs).length === 0 && (!estEntreprise || Boolean(valeurs.departement_id))

  const sauvegarde = useMutation({
    mutationFn: async (v: ValeursFiche): Promise<Sujet> => {
      const donnees = charge(v)
      if (sujet) return sujetsApi.enregistrer(sujet.id, donnees)
      return sujetsApi.creer({ ...donnees, ...(source ? { projet_source_id: source } : {}) })
    },
    onSuccess: (s, v) => {
      dernierEnvoi.current = JSON.stringify(charge(v))
      setEnregistreLe(new Date())
      setErreursServeur({})
      if (!sujet) {
        // L'adresse suit le brouillon créé, sans recharger l'éditeur (la saisie continue).
        window.history.replaceState(window.history.state, '', `/sujets/${s.id}/modifier`)
      }
      setSujet(s)
      void client.invalidateQueries({ queryKey: ['sujets'] })
    },
  })

  // Sauvegarde automatique des brouillons, 1,5 s après la dernière frappe.
  useEffect(() => {
    if (!brouillon || valeurs.titre.trim().length < 3 || sauvegarde.isPending) return
    if (estEntreprise && !sujet && !valeurs.departement_id) return
    if (JSON.stringify(charge(valeurs)) === dernierEnvoi.current) return
    const minuterie = window.setTimeout(() => {
      sauvegarde.mutate(valeurs)
    }, 1500)
    return () => {
      window.clearTimeout(minuterie)
    }
  }, [valeurs, brouillon, estEntreprise, sujet, sauvegarde])

  const soumission = useMutation({
    mutationFn: async () => {
      const s = await sujetsApi.enregistrer(sujet?.id ?? (await sujetsApi.creer(charge(valeurs))).id, charge(valeurs))
      if (s.statut.code === 'BROUILLON' || s.statut.code === 'REFUSE') return (await sujetsApi.soumettre(s.id)).message ?? 'Fiche soumise.'
      return 'Modifications enregistrées : une nouvelle version de la fiche est visible dans l’historique.'
    },
    onSuccess: (message) => {
      toast.show(message, 'success')
      setApercu(false)
      void client.invalidateQueries({ queryKey: ['sujets'] })
      void navigate(sujet ? `/sujets/${sujet.id}` : estEtudiant ? '/idees' : '/mes-sujets')
    },
    onError: (e) => {
      setApercu(false)
      if (e instanceof ApiError && e.status === 422) {
        setErreursServeur(Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0] ?? ''])))
      }
      toast.show(messageErreur(e), 'error')
    },
  })

  const maj = <K extends keyof ValeursFiche>(cle: K, valeur: ValeursFiche[K]) => {
    setValeurs((v) => ({ ...v, [cle]: valeur }))
  }
  const erreur = (cle: keyof ErreursFiche) => erreursServeur[cle] ?? undefined
  const filiere = filieres.data?.find((f) => f.id === valeurs.filiere_id)?.libelle ?? sujet?.departement.nom ?? null
  const auteurs = sujet?.fiche.auteurs ?? [estEtudiant ? 'Membres de votre équipe' : moi.nom_complet]

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={estEtudiant ? 'Mes idées' : 'Proposition de sujet'}
        title={sujet ? `Fiche : ${sujet.titre}` : estEtudiant ? 'Nouvelle idée de projet' : 'Nouvelle proposition de sujet'}
        description="Remplissez les rubriques dans l'ordre de la fiche officielle. Le brouillon est enregistré automatiquement ; vous pourrez prévisualiser la fiche avant de la soumettre."
        icon={<FilePenLine aria-hidden className="size-5" />}
      />
      {sujet?.statut.code === 'REFUSE' && sujet.motif_refus ? (
        <Alert tone="warning" title="Fiche refusée par le département">
          {sujet.motif_refus}
        </Alert>
      ) : null}
      {sujet && !brouillon ? (
        <Alert tone="info">Cette fiche est déjà {sujet.statut.libelle.toLowerCase()} : chaque modification enregistrée crée une nouvelle version, visible dans l'historique.</Alert>
      ) : null}
      {source && !sujet ? <Alert tone="info">Vous reprenez un projet antérieur : décrivez ce que votre équipe va améliorer ou prolonger.</Alert> : null}

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_300px]">
        <div className="flex flex-col gap-5">
          <Card>
            <CardHeader title="1. Identification du projet" />
            <CardBody className="grid grid-cols-1 gap-4 md:grid-cols-2">
              <div className="md:col-span-2">
                <Input
                  id="titre"
                  label="Titre du projet"
                  placeholder="Conception et réalisation d'un…"
                  hint="Un titre précis, qui annonce le résultat attendu."
                  error={erreur('titre')}
                  value={valeurs.titre}
                  onChange={(e) => {
                    maj('titre', e.target.value)
                  }}
                />
              </div>
              <div className="flex flex-col gap-2 md:col-span-2">
                <span className="text-[0.86rem] font-bold text-info">Auteur (s)</span>
                <p className="rounded-[10px] border border-dashed border-border-strong bg-surface-muted px-3 py-2 text-[0.88rem] text-fg-muted">
                  {auteurs.join(', ')} <span className="text-xs text-fg-subtle">· rempli automatiquement</span>
                </p>
              </div>
              <Select
                id="nature"
                label="Type de projet"
                options={[
                  { value: 'ACADEMIQUE', label: 'Projet académique' },
                  { value: 'ENTREPRISE', label: 'Projet entreprise' },
                ]}
                value={valeurs.nature}
                onChange={(e) => {
                  maj('nature', e.target.value as ValeursFiche['nature'])
                }}
              />
              <Select
                id="type_projet"
                label="Projet de fin d'année ou d'études"
                disabled={estEtudiant || !brouillon}
                hint={estEtudiant ? 'Celui de votre équipe.' : undefined}
                options={[
                  { value: 'PFA', label: "Projet de fin d'année (PFA)" },
                  { value: 'PFE', label: "Projet de fin d'études (PFE)" },
                ]}
                value={valeurs.type_projet}
                onChange={(e) => {
                  maj('type_projet', e.target.value as ValeursFiche['type_projet'])
                }}
              />
              {estEntreprise ? (
                <div className="md:col-span-2">
                  <Select
                    id="departement_id"
                    label="Département destinataire"
                    placeholder="Choisir un département"
                    disabled={Boolean(sujet)}
                    options={enOptions(departements.data)}
                    error={erreur('departement_id')}
                    value={valeurs.departement_id ?? ''}
                    onChange={(e) => {
                      maj('departement_id', e.target.value)
                    }}
                  />
                </div>
              ) : null}
            </CardBody>
          </Card>

          <Card>
            <CardHeader title="2. Résumé succinct" />
            <CardBody className="flex flex-col gap-5">
              <Textarea
                placeholder="Présentez le contexte et le besoin"
                id="description"
                rows={6}
                label="Description du projet"
                hint="Contexte, problème à résoudre et solution envisagée, en quelques paragraphes."
                error={erreur('description')}
                value={valeurs.description}
                onChange={(e) => {
                  maj('description', e.target.value)
                }}
              />
              <Textarea
                placeholder="ex. Concevoir un système de suivi énergétique"
                id="objectif_general"
                rows={3}
                label="Objectif général"
                hint="Une phrase qui commence par un verbe : « Concevoir et développer… »."
                error={erreur('objectif_general')}
                value={valeurs.objectif_general}
                onChange={(e) => {
                  maj('objectif_general', e.target.value)
                }}
              />
              <ListeDynamique
                label="Objectifs spécifiques"
                aide="Un objectif par élément, qui commence par un verbe (Étudier…, Concevoir…, Tester…). Au moins deux."
                placeholder="Étudier le fonctionnement de…"
                elements={valeurs.objectifs_specifiques}
                error={erreur('objectifs_specifiques')}
                onChange={(l) => {
                  maj('objectifs_specifiques', l)
                }}
              />
              <ListeDynamique
                label="Tâches à réaliser"
                aide="Une tâche par élément, dans l'ordre où elles seront menées. Au moins deux."
                placeholder="Recherche bibliographique sur…"
                elements={valeurs.taches}
                error={erreur('taches')}
                onChange={(l) => {
                  maj('taches', l)
                }}
              />
            </CardBody>
          </Card>

          <Card>
            <CardHeader title="3. Profil et références" />
            <CardBody className="flex flex-col gap-5">
              <ListeDynamique
                label="Mots clés"
                aide="Un mot ou une expression par élément ; ils seront affichés séparés par « ; ». Au moins deux."
                placeholder="Intelligence artificielle"
                elements={valeurs.mots_cles}
                error={erreur('mots_cles')}
                onChange={(l) => {
                  maj('mots_cles', l)
                }}
              />
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                <Select
                  id="niveau_etude"
                  label="Niveau d'étude requis"
                  placeholder="Choisir un niveau"
                  options={NIVEAUX}
                  error={erreur('niveau_etude')}
                  value={valeurs.niveau_etude}
                  onChange={(e) => {
                    maj('niveau_etude', e.target.value)
                  }}
                />
                <Select
                  id="filiere_id"
                  label="Filière concernée"
                  placeholder="Celle du département"
                  options={enOptions(filieres.data)}
                  value={valeurs.filiere_id}
                  onChange={(e) => {
                    maj('filiere_id', e.target.value)
                  }}
                />
                <div className="md:col-span-2">
                  <Input
                    id="competences"
                    label="Compétences recherchées"
                    placeholder="Programmation, algorithmique, systèmes embarqués…"
                    hint="Affichées entre parenthèses après la filière."
                    value={valeurs.competences}
                    onChange={(e) => {
                      maj('competences', e.target.value)
                    }}
                  />
                </div>
              </div>
              <ListeDynamique
                label={bibliographieFacultative ? 'Bibliographies (facultatif)' : 'Bibliographies'}
                minimum={bibliographieFacultative ? 0 : 2}
                aide={`Une référence par élément, numérotée automatiquement. Format : « Auteurs. Titre, Éditeur, année » ou « Site web : nom – URL ».${bibliographieFacultative ? '' : ' Au moins deux.'}`}
                placeholder="Messenger, R. Photovoltaic Systems Engineering, CRC Press, 2010."
                numerotation="crochets"
                multiligne
                elements={valeurs.bibliographies}
                error={erreur('bibliographies')}
                onChange={(l) => {
                  maj('bibliographies', l)
                }}
              />
            </CardBody>
          </Card>
        </div>

        <aside className="flex flex-col gap-4 xl:sticky xl:top-[85px] xl:self-start">
          <Card>
            <CardHeader title="Avancement de la fiche" />
            <CardBody className="flex flex-col gap-3">
              <ul className="flex flex-col gap-1.5">
                {RUBRIQUES.map((r) => (
                  <li key={r.cle} className={cn('flex items-center gap-2 text-[0.84rem]', erreurs[r.cle] ? 'text-fg-muted' : 'text-success')}>
                    {erreurs[r.cle] ? <CircleDashed aria-hidden className="size-4 shrink-0" /> : <CheckCircle2 aria-hidden className="size-4 shrink-0" />}
                    <span>{r.libelle}</span>
                    <span className="sr-only">{erreurs[r.cle] ? ' : à compléter' : ' : complet'}</span>
                  </li>
                ))}
              </ul>
              <p role="status" className="flex items-center gap-1.5 text-xs text-fg-subtle">
                {sauvegarde.isPending ? (
                  <>
                    <LoaderCircle aria-hidden className="size-3.5 animate-spin" /> Enregistrement…
                  </>
                ) : enregistreLe ? (
                  <>
                    <CloudCheck aria-hidden className="size-3.5 text-success" /> Brouillon enregistré à {enregistreLe.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}
                  </>
                ) : brouillon ? (
                  'Le brouillon est enregistré automatiquement dès que le titre est saisi.'
                ) : null}
              </p>
              {sauvegarde.isError ? <Alert tone="danger">{messageErreur(sauvegarde.error)}</Alert> : null}
              {brouillon ? (
                <Button
                  variant="secondary"
                  icon={<Save aria-hidden className="size-4" />}
                  loading={sauvegarde.isPending}
                  disabled={valeurs.titre.trim().length < 3}
                  onClick={() => {
                    sauvegarde.mutate(valeurs)
                  }}
                >
                  Enregistrer le brouillon
                </Button>
              ) : null}
              <Button
                icon={<Eye aria-hidden className="size-4" />}
                disabled={!complete}
                onClick={() => {
                  setApercu(true)
                }}
              >
                Prévisualiser
              </Button>
              {!complete ? <p className="text-xs text-fg-subtle">Complétez toutes les rubriques pour prévisualiser la fiche.</p> : null}
            </CardBody>
          </Card>
          <SuggestionsSimilaires texte={{ titre: valeurs.titre, description: valeurs.description, mots_cles: valeurs.mots_cles, ...(sujet ? { exclure: sujet.id } : {}) }} />
        </aside>
      </div>

      <Modal
        open={apercu}
        size="xl"
        title="Aperçu de la fiche de projet"
        onClose={() => {
          setApercu(false)
        }}
        footer={
          <>
            <Button
              variant="secondary"
              icon={<FilePenLine aria-hidden className="size-4" />}
              onClick={() => {
                setApercu(false)
              }}
            >
              Corriger
            </Button>
            <Button
              icon={<Send aria-hidden className="size-4" />}
              loading={soumission.isPending}
              onClick={() => {
                soumission.mutate()
              }}
            >
              {brouillon || sujet.statut.code === 'REFUSE' ? 'Confirmer et soumettre' : 'Enregistrer les modifications'}
            </Button>
          </>
        }
      >
        <div className="rounded-xl bg-surface-strong p-4">
          <FichePreview valeurs={valeurs} auteurs={auteurs} institut={sujet?.departement.institut ?? null} filiere={filiere} />
        </div>
      </Modal>
    </div>
  )
}
