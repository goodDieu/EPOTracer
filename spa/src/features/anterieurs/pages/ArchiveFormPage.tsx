import { useState } from 'react'
import { useNomFilAriane } from '@/components/layout/useNomFilAriane'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Archive, Save } from 'lucide-react'
import { useNavigate, useParams } from 'react-router'
import { Alert, Button, Card, CardBody, CardHeader, ChargementPage, ErreurRequete, Input, PageHeader, Select, Textarea, useToast } from '@/components/ui'
import { useDepartementsOptions, useFilieresOptions } from '@/features/admin/hooks'
import { useUtilisateur } from '@/features/auth/hooks'
import { messageErreur } from '@/features/auth/errors'
import { ApiError } from '@/lib/api'
import { ListeDynamique } from '@/features/sujets/components/ListeDynamique'
import { anterieursApi } from '../api'
import { ETATS_PROTOTYPE, TYPES_PROJET, type Archive as FicheArchive, type ValeursArchive } from '../types'

const VIDE: ValeursArchive = {
  departement_id: '',
  filiere_id: '',
  classe: '',
  annee: '',
  type_projet: '',
  reference: '',
  titre: '',
  resume: '',
  objectifs: '',
  resultats: '',
  etat_prototype: '',
  difficultes: '',
  pistes_amelioration: '',
  mots_cles: [''],
  etudiants: [''],
  encadrants: [''],
  encadrants_comptes: [],
  entreprise: '',
  materiel: [''],
}

function depuisArchive(a: FicheArchive): ValeursArchive {
  const auMoinsUn = (l: string[]) => (l.length ? l : [''])
  return {
    departement_id: a.departement.id,
    filiere_id: a.filiere.id,
    classe: a.classe ?? '',
    annee: a.annee,
    type_projet: a.type_projet?.code ?? '',
    reference: a.reference ?? '',
    titre: a.titre,
    resume: a.resume,
    objectifs: a.objectifs ?? '',
    resultats: a.resultats ?? '',
    etat_prototype: a.etat_prototype?.code ?? '',
    difficultes: a.difficultes ?? '',
    pistes_amelioration: a.pistes_amelioration ?? '',
    mots_cles: auMoinsUn(a.mots_cles),
    etudiants: auMoinsUn(a.etudiants),
    encadrants: auMoinsUn(a.encadrants),
    encadrants_comptes: a.encadrants_comptes.map((e) => e.id),
    entreprise: a.entreprise ?? '',
    materiel: auMoinsUn(a.materiel.map((m) => m.designation)),
  }
}

/** Ajout ou modification d'un projet antérieur archivé (chef de département, administration). */
export function ArchiveFormPage() {
  const { id } = useParams()
  const archive = useQuery({ queryKey: ['projets-archives', id], queryFn: () => anterieursApi.lire(id ?? ''), enabled: Boolean(id) })
  useNomFilAriane(archive.data?.titre, id ? `/projets-anterieurs/archives/${id}` : undefined)
  if (id && archive.isPending) return <ChargementPage label="Chargement du projet…" />
  if (id && archive.isError) return <ErreurRequete erreur={archive.error} onRessayer={() => void archive.refetch()} />

  return <Formulaire key={id ?? 'nouveau'} archive={archive.data ?? null} />
}

function Formulaire({ archive }: { archive: FicheArchive | null }) {
  const moi = useUtilisateur()
  const toast = useToast()
  const navigate = useNavigate()
  const client = useQueryClient()
  const admin = moi.type_profil.code === 'ADMINISTRATEUR'
  const departements = useDepartementsOptions()
  const [v, setV] = useState<ValeursArchive>(() =>
    archive ? depuisArchive(archive) : { ...VIDE, departement_id: admin ? '' : (moi.chef_departement?.departement_id ?? '') },
  )
  const filieres = useFilieresOptions(v.departement_id || undefined)
  const enseignants = useQuery({
    queryKey: ['references', 'enseignants', v.departement_id],
    queryFn: () => anterieursApi.enseignants(v.departement_id),
    enabled: Boolean(v.departement_id),
  })
  const maj = <K extends keyof ValeursArchive>(cle: K, valeur: ValeursArchive[K]) => {
    setV((x) => ({ ...x, [cle]: valeur }))
  }
  const enregistrement = useMutation({
    mutationFn: () => (archive ? anterieursApi.modifier(archive.id, v) : anterieursApi.creer(v)),
    onSuccess: (a) => {
      toast.show(archive ? 'Projet enregistré.' : 'Projet ajouté en brouillon : complétez ses ressources puis publiez-le.', 'success')
      void client.invalidateQueries({ queryKey: ['projets-archives'] })
      void navigate(`/projets-anterieurs/archives/${a.id}`)
    },
  })
  const erreurs: Record<string, string[]> = enregistrement.error instanceof ApiError && enregistrement.error.status === 422 ? enregistrement.error.errors : {}
  const erreur = (cle: string) => erreurs[cle]?.[0]

  return (
    <form
      noValidate
      className="mx-auto flex max-w-5xl flex-col gap-6"
      onSubmit={(e) => {
        e.preventDefault()
        enregistrement.mutate()
      }}
    >
      <PageHeader
        eyebrow="Projets antérieurs"
        title={archive ? `Modifier : ${archive.titre}` : 'Ajouter un projet antérieur'}
        description="Un projet réalisé avant EPOTracer. Obligatoire : titre, année, département et résumé ; le reste peut être complété plus tard."
        icon={<Archive aria-hidden className="size-5" />}
      />
      {enregistrement.isError && Object.keys(erreurs).length === 0 ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}

      <Card>
        <CardHeader title="1. Identification" />
        <CardBody className="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div className="md:col-span-2">
            <Input
              id="titre"
              label="Titre du projet"
              required
              placeholder="ex. Station météo connectée"
              value={v.titre}
              error={erreur('titre')}
              onChange={(e) => {
                maj('titre', e.target.value)
              }}
            />
          </div>
          <Input
            id="annee"
            label="Année universitaire"
            required
            placeholder="ex. 2022-2023"
            value={v.annee}
            error={erreur('annee')}
            onChange={(e) => {
              maj('annee', e.target.value)
            }}
          />
          <Select
            id="departement"
            label="Département"
            required
            placeholder="Choisir le département"
            value={v.departement_id}
            disabled={!admin}
            error={erreur('departement_id')}
            options={(departements.data ?? []).map((d) => ({ value: d.id, label: d.libelle }))}
            onChange={(e) => {
              setV((x) => ({ ...x, departement_id: e.target.value, filiere_id: '', encadrants_comptes: [] }))
            }}
          />
          <Select
            id="filiere"
            label="Filière"
            placeholder={v.departement_id ? 'Choisir une filière' : "Choisissez d'abord le département"}
            disabled={!v.departement_id}
            error={erreur('filiere_id')}
            value={v.filiere_id}
            options={(filieres.data ?? []).map((f) => ({ value: f.id, label: f.libelle }))}
            onChange={(e) => {
              maj('filiere_id', e.target.value)
            }}
          />
          <Input
            id="classe"
            label="Classe"
            placeholder="ex. CI2 GL (classe d'origine, facultatif)"
            value={v.classe}
            onChange={(e) => {
              maj('classe', e.target.value)
            }}
          />
          <Select
            id="type"
            label="Type de projet"
            placeholder="Facultatif"
            value={v.type_projet}
            options={TYPES_PROJET}
            onChange={(e) => {
              maj('type_projet', e.target.value)
            }}
          />
          <Input
            id="reference"
            label="Référence"
            placeholder="ex. PFA-2023-012"
            value={v.reference}
            onChange={(e) => {
              maj('reference', e.target.value)
            }}
          />
        </CardBody>
      </Card>

      <Card>
        <CardHeader title="2. Contenu" />
        <CardBody className="flex flex-col gap-4">
          <Textarea
            id="resume"
            label="Résumé"
            required
            rows={4}
            placeholder="Le besoin, la solution réalisée et son fonctionnement, en quelques phrases."
            value={v.resume}
            error={erreur('resume')}
            onChange={(e) => {
              maj('resume', e.target.value)
            }}
          />
          <ListeDynamique
            label="Mots clés"
            aide="Ils servent à retrouver le projet et à le proposer comme projet similaire."
            placeholder="ex. IoT"
            minimum={0}
            elements={v.mots_cles}
            onChange={(l) => {
              maj('mots_cles', l)
            }}
          />
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            <Textarea
              id="objectifs"
              label="Objectifs"
              rows={3}
              placeholder="Ce que le projet devait atteindre."
              value={v.objectifs}
              onChange={(e) => {
                maj('objectifs', e.target.value)
              }}
            />
            <Textarea
              id="resultats"
              label="Résultats obtenus"
              rows={3}
              placeholder="Ce qui a été réellement livré."
              value={v.resultats}
              onChange={(e) => {
                maj('resultats', e.target.value)
              }}
            />
          </div>
        </CardBody>
      </Card>

      <Card>
        <CardHeader title="3. Pour l’équipe qui reprendra le sujet" />
        <CardBody className="flex flex-col gap-4">
          <Select
            id="etat"
            label="État du prototype"
            placeholder="Non renseigné"
            value={v.etat_prototype}
            options={ETATS_PROTOTYPE}
            onChange={(e) => {
              maj('etat_prototype', e.target.value)
            }}
          />
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            <Textarea
              id="difficultes"
              label="Difficultés rencontrées"
              rows={4}
              placeholder="ex. Portée radio insuffisante au-delà de 200 m."
              value={v.difficultes}
              onChange={(e) => {
                maj('difficultes', e.target.value)
              }}
            />
            <Textarea
              id="pistes"
              label="Pistes d’amélioration"
              rows={4}
              placeholder="ex. Ajouter une alimentation solaire."
              value={v.pistes_amelioration}
              onChange={(e) => {
                maj('pistes_amelioration', e.target.value)
              }}
            />
          </div>
          <ListeDynamique
            label="Matériel utilisé"
            aide="Un composant par ligne."
            placeholder="ex. ESP32"
            minimum={0}
            elements={v.materiel}
            onChange={(l) => {
              maj('materiel', l)
            }}
          />
        </CardBody>
      </Card>

      <Card>
        <CardHeader title="4. Équipe et encadrement" />
        <CardBody className="grid grid-cols-1 gap-4 md:grid-cols-2">
          <ListeDynamique
            label="Étudiants"
            aide="Noms affichés sur la fiche publiée."
            placeholder="ex. Awa Ouédraogo"
            minimum={0}
            elements={v.etudiants}
            onChange={(l) => {
              maj('etudiants', l)
            }}
          />
          <ListeDynamique
            label="Encadrants"
            aide="Noms tels qu'ils apparaîtront sur la fiche."
            placeholder="ex. Dr Salif Ouattara"
            minimum={0}
            elements={v.encadrants}
            onChange={(l) => {
              maj('encadrants', l)
            }}
          />
          <fieldset className="md:col-span-2">
            <legend className="mb-2 text-[0.84rem] font-bold text-fg">Encadrants ayant un compte EPOTracer</legend>
            <p className="mb-2 text-xs text-fg-muted">Ils pourront compléter les ressources de ce projet.</p>
            {v.departement_id === '' ? (
              <p className="text-xs text-fg-muted">Choisissez d’abord le département.</p>
            ) : (
              <div className="flex max-h-48 flex-col gap-1.5 overflow-auto rounded-lg border border-border p-2">
                {(enseignants.data ?? []).map((e) => (
                  <label key={e.id} className="flex items-center gap-2 text-[0.86rem]">
                    <input
                      type="checkbox"
                      checked={v.encadrants_comptes.includes(e.id)}
                      onChange={(ev) => {
                        maj('encadrants_comptes', ev.target.checked ? [...v.encadrants_comptes, e.id] : v.encadrants_comptes.filter((x) => x !== e.id))
                      }}
                    />
                    {e.libelle}
                  </label>
                ))}
              </div>
            )}
          </fieldset>
          <Input
            id="entreprise"
            label="Entreprise partenaire"
            placeholder="Facultatif"
            value={v.entreprise}
            onChange={(e) => {
              maj('entreprise', e.target.value)
            }}
          />
        </CardBody>
      </Card>

      <div className="flex justify-end gap-2">
        <Button
          variant="secondary"
          onClick={() => {
            void navigate(-1)
          }}
        >
          Annuler
        </Button>
        <Button type="submit" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
          {archive ? 'Enregistrer' : 'Ajouter en brouillon'}
        </Button>
      </div>
    </form>
  )
}

export default ArchiveFormPage
