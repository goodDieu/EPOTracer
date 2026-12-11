import { useState } from 'react'
import { useNomFilAriane } from '@/components/layout/useNomFilAriane'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BookOpenText, FileStack, CheckCircle2, ClipboardCheck, FileDown, FileText, GraduationCap, Hand, History, MessageSquareText, Pencil, Send, Trash2, UserMinus, XCircle } from 'lucide-react'
import { Link, useNavigate, useParams } from 'react-router'
import { Alert, Badge, Button, Card, CardBody, CardHeader, ConfirmDialog, FileDropzone, Modal, PageHeader, Select, Textarea, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { useUtilisateur } from '@/features/auth/hooks'
import { entreprisesApi } from '@/features/entreprises/api'
import { telecharger } from '@/lib/api'
import { formatDateHeure } from '@/lib/format'
import { sujetsApi } from '../api'
import { FichePreview } from '../components/FichePreview'
import { HistoriqueTimeline } from '../components/HistoriqueTimeline'
import { TON_STATUT } from '../statut'
import type { Sujet } from '../types'
import { ProjetsSimilairesDuSujet } from '../components/ProjetsSimilaires'

/** Fiche d'un sujet (rendue comme le modèle), son encadrement, son historique et les actions permises. */
export function SujetDetailPage() {
  const { id = '' } = useParams()
  const sujet = useQuery({ queryKey: ['sujets', id], queryFn: () => sujetsApi.lire(id) })
  useNomFilAriane(sujet.data?.titre ?? undefined)

  if (sujet.isPending) return <ChargementPage label="Chargement du sujet…" />
  if (sujet.isError) return <ErreurRequete erreur={sujet.error} onRessayer={() => void sujet.refetch()} />

  return <Detail sujet={sujet.data} />
}

function Detail({ sujet }: { sujet: Sujet }) {
  const moi = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const navigate = useNavigate()
  const [confirmer, setConfirmer] = useState<null | 'soumettre' | 'retirer' | 'choisir' | 'evaluation' | 'accepter' | 'retirer-encadrement'>(null)
  const [refus, setRefus] = useState(false)
  const [motif, setMotif] = useState('')
  const [avis, setAvis] = useState(false)
  const [sens, setSens] = useState('FAVORABLE')
  const [commentaire, setCommentaire] = useState('')
  const p = sujet.permissions
  const jEncadre = sujet.encadrants.some((e) => e.id === moi.id)
  const placeLibre = (role: string) => !sujet.encadrants.some((e) => e.role.code === role)

  const rafraichir = () => {
    void client.invalidateQueries({ queryKey: ['sujets'] })
    void client.invalidateQueries({ queryKey: ['equipes'] })
    void client.invalidateQueries({ queryKey: ['projets'] })
  }
  const action = useMutation({
    mutationFn: async (type: string): Promise<string> => {
      switch (type) {
        case 'soumettre':
          return (await sujetsApi.soumettre(sujet.id)).message ?? 'Fiche soumise.'
        case 'retirer': {
          const r = await sujetsApi.retirer(sujet.id)
          return r ? 'Sujet retiré.' : 'Brouillon supprimé.'
        }
        case 'choisir':
          return (await sujetsApi.choisir(sujet.id)).message
        case 'evaluation':
          await sujetsApi.ouvrirEvaluation(sujet.id)
          return 'Évaluation ouverte : les enseignants du département sont invités à donner leur avis.'
        case 'accepter':
          await sujetsApi.decider(sujet.id, 'ACCEPTEE')
          return 'Sujet accepté.'
        case 'refuser':
          await sujetsApi.decider(sujet.id, 'REFUSEE', motif)
          return 'Sujet refusé : son auteur est prévenu.'
        case 'avis':
          await sujetsApi.avis(sujet.id, sens, commentaire)
          return 'Votre avis est enregistré.'
        case 'ENCADRANT':
        case 'CO_ENCADRANT':
          await sujetsApi.encadrer(sujet.id, type)
          return 'Vous êtes inscrit(e) à l’encadrement de ce sujet.'
        case 'retirer-encadrement':
          await sujetsApi.retirerEncadrement(sujet.id)
          return 'Vous ne faites plus partie de l’encadrement.'
        default:
          return ''
      }
    },
    onSuccess: (message, type) => {
      toast.show(message, 'success')
      setConfirmer(null)
      setRefus(false)
      setAvis(false)
      rafraichir()
      if (type === 'retirer' && sujet.statut.code === 'BROUILLON' && sujet.version === 0) void navigate(-1)
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      setConfirmer(null)
    },
  })

  const exporter = (format: 'pdf' | 'docx') => {
    sujetsApi.exporter(sujet.id, format, `fiche-${sujet.titre.slice(0, 40)}`).catch((e: unknown) => {
      toast.show(messageErreur(e), 'error')
    })
  }

  const valeurs = {
    titre: sujet.titre,
    type_projet: sujet.type_projet.code,
    nature: sujet.nature.code,
    description: sujet.fiche.description ?? '',
    objectif_general: sujet.fiche.objectif_general ?? '',
    objectifs_specifiques: sujet.fiche.objectifs_specifiques,
    taches: sujet.fiche.taches,
    mots_cles: sujet.fiche.mots_cles,
    niveau_etude: sujet.fiche.niveau_etude?.code ?? '',
    filiere_id: sujet.fiche.filiere?.id ?? '',
    competences: sujet.fiche.competences ?? '',
    bibliographies: sujet.fiche.bibliographies,
  }

  return (
    <div className="flex flex-col gap-6">
      <PageHeader
        eyebrow={sujet.origine.libelle}
        title={sujet.titre}
        icon={<BookOpenText aria-hidden className="size-5" />}
        actions={
          <>
            <Button
              variant="secondary"
              icon={<FileDown aria-hidden className="size-4" />}
              onClick={() => {
                exporter('pdf')
              }}
            >
              PDF
            </Button>
            <Button
              variant="secondary"
              icon={<FileText aria-hidden className="size-4" />}
              onClick={() => {
                exporter('docx')
              }}
            >
              Word
            </Button>
            {sujet.specification ? (
              <Button
                variant="secondary"
                icon={<FileStack aria-hidden className="size-4" />}
                onClick={() => {
                  void telecharger(`/sujets/${sujet.id}/cahier-des-charges`, sujet.specification?.nom ?? 'cahier-des-charges.pdf')
                }}
              >
                Cahier des charges
              </Button>
            ) : null}
            {p?.specification ? <SpecificationUpload sujetId={sujet.id} remplace={sujet.specification !== null} /> : null}
            {p?.modifier ? (
              <Link
                to={`/sujets/${sujet.id}/modifier`}
                className="inline-flex min-h-10 items-center gap-2 rounded-lg border border-forest bg-forest px-3.5 text-[0.9rem] font-bold text-on-primary hover:bg-forest-deep"
              >
                <Pencil aria-hidden className="size-4" />
                Modifier la fiche
              </Link>
            ) : null}
          </>
        }
      />

      <div className="flex flex-wrap items-center gap-2">
        <Badge tone={TON_STATUT[sujet.statut.code]}>{sujet.statut.libelle}</Badge>
        <Badge tone="primary">{sujet.type_projet.libelle}</Badge>
        <span className="text-xs text-fg-subtle">
          {sujet.departement.nom} · version {sujet.version}
          {sujet.soumis_le ? ` · soumis le ${formatDateHeure(sujet.soumis_le)}` : ''}
        </span>
      </div>
      {sujet.statut.code === 'REFUSE' && sujet.motif_refus ? (
        <Alert tone="warning" title="Motif du refus">
          {sujet.motif_refus}
        </Alert>
      ) : null}
      {sujet.projet_source ? <Alert tone="info">Reprise du projet antérieur « {sujet.projet_source.titre} ».</Alert> : null}

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[1fr_360px]">
        <div className="overflow-x-auto rounded-xl bg-surface-strong p-4">
          <FichePreview valeurs={valeurs} auteurs={sujet.fiche.auteurs} institut={sujet.departement.institut} filiere={sujet.fiche.filiere?.nom ?? sujet.departement.nom} />
        </div>

        <div className="flex flex-col gap-4">
          <Card>
            <CardHeader title="Actions" icon={<ClipboardCheck aria-hidden className="size-4 text-forest" />} />
            <CardBody className="flex flex-col gap-2">
              {p?.soumettre ? (
                <Button
                  icon={<Send aria-hidden className="size-4" />}
                  onClick={() => {
                    setConfirmer('soumettre')
                  }}
                >
                  Soumettre au département
                </Button>
              ) : null}
              {p?.choisir ? (
                <Button
                  icon={<CheckCircle2 aria-hidden className="size-4" />}
                  onClick={() => {
                    setConfirmer('choisir')
                  }}
                >
                  Choisir ce sujet pour mon équipe
                </Button>
              ) : null}
              {p?.evaluer && sujet.statut.code === 'SOUMIS' ? (
                <Button
                  icon={<ClipboardCheck aria-hidden className="size-4" />}
                  onClick={() => {
                    setConfirmer('evaluation')
                  }}
                >
                  Ouvrir l'évaluation
                </Button>
              ) : null}
              {p?.evaluer && sujet.statut.code === 'EN_EVALUATION' ? (
                <div className="grid grid-cols-2 gap-2">
                  <Button
                    icon={<CheckCircle2 aria-hidden className="size-4" />}
                    onClick={() => {
                      setConfirmer('accepter')
                    }}
                  >
                    Accepter
                  </Button>
                  <Button
                    variant="danger"
                    icon={<XCircle aria-hidden className="size-4" />}
                    onClick={() => {
                      setRefus(true)
                    }}
                  >
                    Refuser
                  </Button>
                </div>
              ) : null}
              {p?.encadrer && sujet.statut.code === 'EN_EVALUATION' && !p.evaluer ? (
                <Button
                  variant="secondary"
                  icon={<MessageSquareText aria-hidden className="size-4" />}
                  onClick={() => {
                    setAvis(true)
                  }}
                >
                  Donner mon avis
                </Button>
              ) : null}
              {p?.encadrer && !jEncadre && ['SOUMIS', 'EN_EVALUATION', 'DISPONIBLE', 'ATTRIBUE'].includes(sujet.statut.code) ? (
                <>
                  {placeLibre('ENCADRANT') ? (
                    <Button
                      variant="secondary"
                      icon={<Hand aria-hidden className="size-4" />}
                      loading={action.isPending}
                      onClick={() => {
                        action.mutate('ENCADRANT')
                      }}
                    >
                      Encadrer ce sujet
                    </Button>
                  ) : null}
                  {placeLibre('CO_ENCADRANT') ? (
                    <Button
                      variant="secondary"
                      icon={<Hand aria-hidden className="size-4" />}
                      loading={action.isPending}
                      onClick={() => {
                        action.mutate('CO_ENCADRANT')
                      }}
                    >
                      Me proposer comme co-encadrant
                    </Button>
                  ) : null}
                </>
              ) : null}
              {jEncadre && moi.type_profil.code === 'ENSEIGNANT' ? (
                <Button
                  variant="ghost"
                  icon={<UserMinus aria-hidden className="size-4" />}
                  onClick={() => {
                    setConfirmer('retirer-encadrement')
                  }}
                >
                  Me retirer de l'encadrement
                </Button>
              ) : null}
              {p?.modifier && sujet.statut.code !== 'ATTRIBUE' ? (
                <Button
                  variant="ghost"
                  icon={<Trash2 aria-hidden className="size-4 text-danger" />}
                  onClick={() => {
                    setConfirmer('retirer')
                  }}
                >
                  {sujet.statut.code === 'BROUILLON' && sujet.version === 0 ? 'Supprimer le brouillon' : 'Retirer le sujet'}
                </Button>
              ) : null}
              {!p || Object.values(p).every((v) => !v) ? <p className="text-[0.84rem] text-fg-subtle">Aucune action disponible pour vous sur ce sujet.</p> : null}
            </CardBody>
          </Card>

          <Card>
            <CardHeader title="Encadrement" icon={<GraduationCap aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              {sujet.encadrants.length ? (
                <ul className="flex flex-col gap-1.5 text-[0.88rem]">
                  {sujet.encadrants.map((e) => (
                    <li key={e.id}>
                      {e.role.libelle} · <strong className="font-bold">Enseignant · {e.nom_complet}</strong>
                    </li>
                  ))}
                </ul>
              ) : (
                <p className="text-[0.86rem] text-fg-muted">Aucun encadrant pour l'instant.</p>
              )}
              {sujet.equipe ? (
                <p className="mt-3 text-[0.86rem] text-fg-muted">
                  Équipe : <strong className="text-fg">{sujet.equipe.nom}</strong>
                </p>
              ) : null}
            </CardBody>
          </Card>

          {sujet.avis?.length ? (
            <Card>
              <CardHeader title={`Avis des enseignants (${sujet.avis.length})`} icon={<MessageSquareText aria-hidden className="size-4 text-forest" />} />
              <CardBody className="flex flex-col gap-3">
                {sujet.avis.map((a) => (
                  <div key={a.enseignant} className="flex flex-col gap-1 text-[0.86rem]">
                    <div className="flex items-center justify-between gap-2">
                      <strong className="font-bold">{a.enseignant}</strong>
                      <Badge tone={a.sens.code === 'FAVORABLE' ? 'success' : a.sens.code === 'RESERVE' ? 'warning' : 'danger'}>{a.sens.libelle}</Badge>
                    </div>
                    {a.commentaire ? <p className="text-fg-muted">{a.commentaire}</p> : null}
                  </div>
                ))}
              </CardBody>
            </Card>
          ) : null}

          <Card>
            <CardHeader title="Historique" description="États, versions et différences, du plus récent au plus ancien." icon={<History aria-hidden className="size-4 text-forest" />} />
            <CardBody>
              <HistoriqueTimeline sujetId={sujet.id} />
            </CardBody>
          </Card>

          <ProjetsSimilairesDuSujet sujetId={sujet.id} />
        </div>
      </div>

      {confirmer ? (
        <ConfirmDialog
          open
          danger={confirmer === 'retirer' || confirmer === 'retirer-encadrement'}
          title={TITRES[confirmer]}
          confirmLabel={BOUTONS[confirmer]}
          loading={action.isPending}
          onClose={() => {
            setConfirmer(null)
          }}
          onConfirm={() => {
            action.mutate(confirmer)
          }}
        >
          <p>{TEXTES[confirmer]}</p>
        </ConfirmDialog>
      ) : null}

      <Modal
        open={refus}
        title="Refuser le sujet"
        onClose={() => {
          setRefus(false)
        }}
        footer={
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setRefus(false)
              }}
            >
              Annuler
            </Button>
            <Button
              variant="danger"
              disabled={motif.trim().length < 5}
              loading={action.isPending}
              onClick={() => {
                action.mutate('refuser')
              }}
            >
              Refuser
            </Button>
          </>
        }
      >
        <Textarea
          placeholder="Expliquez en quelques mots"
          id="motif"
          label="Motif communiqué à l'auteur"
          hint="5 caractères au moins. L'auteur pourra corriger sa fiche et la soumettre de nouveau."
          value={motif}
          onChange={(e) => {
            setMotif(e.target.value)
          }}
        />
      </Modal>

      <Modal
        open={avis}
        title="Avis de pertinence"
        onClose={() => {
          setAvis(false)
        }}
        footer={
          <>
            <Button
              variant="secondary"
              onClick={() => {
                setAvis(false)
              }}
            >
              Annuler
            </Button>
            <Button
              loading={action.isPending}
              onClick={() => {
                action.mutate('avis')
              }}
            >
              Enregistrer mon avis
            </Button>
          </>
        }
      >
        <div className="flex flex-col gap-4">
          <Select
            id="sens"
            label="Votre avis"
            options={[
              { value: 'FAVORABLE', label: 'Favorable' },
              { value: 'RESERVE', label: 'Favorable avec réserves' },
              { value: 'DEFAVORABLE', label: 'Défavorable' },
            ]}
            value={sens}
            onChange={(e) => {
              setSens(e.target.value)
            }}
          />
          <Textarea
            placeholder="ex. Sujet pertinent, à recentrer"
            id="commentaire"
            label="Commentaire (facultatif)"
            value={commentaire}
            onChange={(e) => {
              setCommentaire(e.target.value)
            }}
          />
        </div>
      </Modal>
    </div>
  )
}

const TITRES = {
  soumettre: 'Soumettre la fiche',
  retirer: 'Retirer le sujet',
  choisir: 'Choisir ce sujet',
  evaluation: "Ouvrir l'évaluation",
  accepter: 'Accepter le sujet',
  'retirer-encadrement': "Quitter l'encadrement",
}
const BOUTONS = { soumettre: 'Soumettre', retirer: 'Retirer', choisir: 'Choisir', evaluation: 'Ouvrir', accepter: 'Accepter', 'retirer-encadrement': 'Me retirer' }
const TEXTES = {
  soumettre: 'La fiche sera transmise au chef de département pour évaluation.',
  retirer: 'Le sujet ne sera plus proposé. Son historique reste consultable.',
  choisir: "Ce sujet sera attribué à votre équipe pour l'année : il ne pourra plus être choisi par une autre équipe.",
  evaluation: 'Les enseignants du département seront invités à donner leur avis de pertinence.',
  accepter: "Le sujet rejoindra le catalogue du département (ou sera attribué à l'équipe qui l'a proposé, s'il s'agit d'une idée d'étudiants).",
  'retirer-encadrement': "Votre place d'encadrement sera libérée.",
}

function SpecificationUpload({ sujetId, remplace }: { sujetId: string; remplace: boolean }) {
  const toast = useToast()
  const client = useQueryClient()
  const [ouvert, setOuvert] = useState(false)
  const [fichier, setFichier] = useState<File | null>(null)
  const depot = useMutation({
    mutationFn: (f: File) => entreprisesApi.deposerSpecification(sujetId, f),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
      void client.invalidateQueries({ queryKey: ['sujet', sujetId] })
      void client.invalidateQueries({ queryKey: ['sujets'] })
      setOuvert(false)
    },
  })
  return (
    <>
      <Button
        variant="secondary"
        icon={<FileStack aria-hidden className="size-4" />}
        onClick={() => {
          setOuvert(true)
        }}
      >
        {remplace ? 'Remplacer le cahier des charges' : 'Joindre le cahier des charges'}
      </Button>
      <Modal
        open={ouvert}
        title="Cahier des charges"
        onClose={() => {
          setOuvert(false)
        }}
        footer={
          <Button
            loading={depot.isPending}
            disabled={!fichier}
            onClick={() => {
              if (fichier) depot.mutate(fichier)
            }}
          >
            Déposer
          </Button>
        }
      >
        <div className="flex flex-col gap-4">
          {depot.isError ? <Alert tone="danger">{messageErreur(depot.error)}</Alert> : null}
          <FileDropzone accept=".pdf,.docx,.odt" label="Glissez le cahier des charges ici" hint="PDF, Word ou OpenDocument, 20 Mo au plus." fichier={fichier} onFichier={setFichier} />
        </div>
      </Modal>
    </>
  )
}
