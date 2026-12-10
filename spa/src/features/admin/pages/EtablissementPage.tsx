import { useEffect, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ImageUp, Landmark, Mail, Save } from 'lucide-react'
import { useForm } from 'react-hook-form'
import { Alert, Button, Card, CardBody, CardHeader, FileDropzone, Input, PageHeader, useToast, ChargementPage, ErreurRequete } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import { adminApi } from '../api'
import { TestCourriel } from '../components/TestCourriel'
import type { Etablissement } from '../types'

type Champs = Omit<Etablissement, 'logo_url' | 'annee_ouverte'>
const CHAMPS = ['nom', 'sigle', 'ministere', 'secretariat', 'direction', 'direction_adjointe', 'pays', 'devise', 'ville', 'email_expediteur', 'nom_expediteur'] as const

/** Réglages propres à l'établissement : rien n'est codé en dur, tout se règle ici. */
export function EtablissementPage() {
  const toast = useToast()
  const client = useQueryClient()
  const [logo, setLogo] = useState<File | null>(null)
  const etablissement = useQuery({ queryKey: ['etablissement'], queryFn: () => adminApi.etablissement() })
  const {
    register,
    handleSubmit,
    reset,
    setError,
    formState: { errors },
  } = useForm<Champs>()

  useEffect(() => {
    if (etablissement.data) {
      reset(Object.fromEntries(CHAMPS.map((c) => [c, etablissement.data[c] ?? ''])))
    }
  }, [etablissement.data, reset])

  const enregistrement = useMutation({
    mutationFn: (v: Champs) => adminApi.modifierEtablissement(Object.fromEntries(Object.entries(v).map(([k, x]) => [k, x === '' ? null : x]))),
    onSuccess: (d) => {
      client.setQueryData(['etablissement'], d)
      toast.show('Réglages enregistrés.', 'success')
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, [...CHAMPS])
    },
  })

  const envoiLogo = useMutation({
    mutationFn: (f: File) => adminApi.televerserLogo(f),
    onSuccess: (d) => {
      client.setQueryData(['etablissement'], d)
      setLogo(null)
      toast.show('Logo mis à jour.', 'success')
    },
  })

  if (etablissement.isPending) return <ChargementPage label="Chargement…" />
  if (etablissement.isError) return <ErreurRequete erreur={etablissement.error} onRessayer={() => void etablissement.refetch()} />

  return (
    <div className="mx-auto flex max-w-5xl flex-col gap-6">
      <PageHeader
        eyebrow="Administration"
        title="Établissement"
        description="Ces informations figurent sur les fiches de projet, les exports PDF et les e-mails envoyés."
        icon={<Landmark aria-hidden className="size-5" />}
      />
      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader title="Identité et en-tête officiel" icon={<Landmark aria-hidden className="size-4 text-forest" />} />
          <CardBody>
            <form
              id="formulaire-etablissement"
              noValidate
              className="grid grid-cols-1 gap-4 sm:grid-cols-2"
              onSubmit={handleSubmit((v) => {
                enregistrement.mutate(v)
              })}
            >
              {enregistrement.isError && !Object.keys(errors).length ? (
                <div className="sm:col-span-2">
                  <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert>
                </div>
              ) : null}
              <div className="sm:col-span-2">
                <Input placeholder="ex. Sawadogo" id="nom" label="Nom de l'établissement" error={errors.nom?.message} {...register('nom')} />
              </div>
              <Input id="sigle" label="Sigle" placeholder="EPO" error={errors.sigle?.message} {...register('sigle')} />
              <Input placeholder="ex. Ouagadougou" id="ville" label="Ville" error={errors.ville?.message} {...register('ville')} />
              <div className="sm:col-span-2">
                <Input
                  placeholder="ex. Ministère de l'Enseignement supérieur"
                  id="ministere"
                  label="Ministère de tutelle"
                  hint="Première ligne de l'en-tête des fiches."
                  error={errors.ministere?.message}
                  {...register('ministere')}
                />
              </div>
              <div className="sm:col-span-2">
                <Input id="secretariat" label="Secrétariat" placeholder="Secrétariat Général" error={errors.secretariat?.message} {...register('secretariat')} />
              </div>
              <div className="sm:col-span-2">
                <Input id="direction" label="Direction" placeholder="Direction Générale" error={errors.direction?.message} {...register('direction')} />
              </div>
              <div className="sm:col-span-2">
                <Input
                  placeholder="ex. Direction des études"
                  id="direction_adjointe"
                  label="Direction adjointe"
                  hint="Dernière ligne avant l'institut sur la fiche de projet."
                  error={errors.direction_adjointe?.message}
                  {...register('direction_adjointe')}
                />
              </div>
              <Input placeholder="ex. Burkina Faso" id="pays" label="Pays" error={errors.pays?.message} {...register('pays')} />
              <Input id="devise" label="Devise nationale" placeholder="Unité - Progrès - Justice" error={errors.devise?.message} {...register('devise')} />
              <Input
                placeholder="ex. scolarite@epo.bf"
                id="email_expediteur"
                type="email"
                label="E-mail de réponse"
                hint="Adresse à laquelle les destinataires peuvent répondre. L'expéditeur réel est réglé dans le .env (Brevo)."
                icon={<Mail aria-hidden className="size-4" />}
                error={errors.email_expediteur?.message}
                {...register('email_expediteur')}
              />
              <Input placeholder="ex. Scolarité EPO" id="nom_expediteur" label="Nom de l'expéditeur" hint="Remplace « EPOTracer » comme nom affiché." error={errors.nom_expediteur?.message} {...register('nom_expediteur')} />
              <div className="flex justify-end sm:col-span-2">
                <Button type="submit" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
                  Enregistrer
                </Button>
              </div>
            </form>
          </CardBody>
        </Card>

        <Card>
          <CardHeader title="Logo" icon={<ImageUp aria-hidden className="size-4 text-forest" />} />
          <CardBody className="flex flex-col gap-4">
            <div className="flex justify-center">
              <img src={etablissement.data.logo_url ?? '/logo_epo.jpeg'} alt={`Logo actuel de ${etablissement.data.nom}`} className="size-28 rounded-2xl border border-border object-contain" />
            </div>
            <FileDropzone accept="image/png,image/jpeg,image/webp" label="Choisir un nouveau logo" hint="PNG, JPEG ou WebP · 2 Mo au plus" fichier={logo} onFichier={setLogo} />
            {envoiLogo.isError ? <Alert tone="danger">{messageErreur(envoiLogo.error)}</Alert> : null}
            <Button
              disabled={!logo}
              loading={envoiLogo.isPending}
              icon={<ImageUp aria-hidden className="size-4" />}
              onClick={() => {
                if (logo) envoiLogo.mutate(logo)
              }}
            >
              Mettre à jour le logo
            </Button>
            {etablissement.data.annee_ouverte ? (
              <p className="text-center text-xs text-fg-muted">Année universitaire ouverte : {etablissement.data.annee_ouverte}</p>
            ) : (
              <Alert tone="warning">Aucune année universitaire n'est ouverte. Ouvrez-en une dans « Organisation ».</Alert>
            )}
          </CardBody>
        </Card>
        <div className="lg:col-start-3">
          <TestCourriel />
        </div>
      </div>
    </div>
  )
}
