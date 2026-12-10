import { useEffect } from 'react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Save } from 'lucide-react'
import { useForm, useWatch } from 'react-hook-form'
import { z } from 'zod'
import { Alert, Button, Input, Modal, Select, useToast } from '@/components/ui'
import { appliquerErreursChamps, messageErreur } from '@/features/auth/errors'
import { adminApi } from '../api'
import { enOptions, useClassesOptions, useDepartementsOptions } from '../hooks'
import type { EtudiantAutorise } from '../types'

const schema = z.object({
  ine: z
    .string()
    .trim()
    .toUpperCase()
    .regex(/^[A-Z0-9]{6,30}$/, "L'INE ne contient que des lettres et des chiffres (6 à 30 caractères)."),
  email: z.string().trim().min(1, "Saisissez l'adresse e-mail.").pipe(z.email('Adresse e-mail invalide.')),
  departement_id: z.string().min(1, 'Choisissez le département.'),
  classe_id: z.string(),
})
type Valeurs = z.infer<typeof schema>

interface Props {
  open: boolean
  ligne: EtudiantAutorise | null
  onClose: () => void
}

export function EtudiantAutoriseModal({ open, ligne, onClose }: Props) {
  const toast = useToast()
  const client = useQueryClient()
  const {
    register,
    handleSubmit,
    reset,
    setError,
    setValue,
    control,
    formState: { errors },
  } = useForm<Valeurs>({ resolver: zodResolver(schema), defaultValues: { ine: '', email: '', departement_id: '', classe_id: '' } })

  useEffect(() => {
    if (open) {
      reset(ligne ? { ine: ligne.ine, email: ligne.email, departement_id: ligne.departement.id, classe_id: ligne.classe?.id ?? '' } : { ine: '', email: '', departement_id: '', classe_id: '' })
    }
  }, [open, ligne, reset])

  const departementId = useWatch({ control, name: 'departement_id' })
  const departements = useDepartementsOptions()
  const classes = useClassesOptions(departementId || undefined)

  const enregistrement = useMutation({
    mutationFn: (v: Valeurs) => {
      const donnees = { ...v, classe_id: v.classe_id || null }
      return ligne ? adminApi.listeOfficielle.modifier(ligne.id, donnees) : adminApi.listeOfficielle.creer(donnees)
    },
    onSuccess: () => {
      toast.show(ligne ? 'Ligne mise à jour.' : 'Étudiant ajouté à la liste officielle.', 'success')
      void client.invalidateQueries({ queryKey: ['admin', 'liste-officielle'] })
      onClose()
    },
    onError: (e) => {
      appliquerErreursChamps(e, setError, ['ine', 'email', 'departement_id', 'classe_id'])
    },
  })

  return (
    <Modal
      open={open}
      title={ligne ? 'Modifier un étudiant de la liste' : 'Ajouter un étudiant à la liste'}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            Annuler
          </Button>
          <Button type="submit" form="formulaire-liste" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
            Enregistrer
          </Button>
        </>
      }
    >
      <form
        id="formulaire-liste"
        noValidate
        className="flex flex-col gap-4"
        onSubmit={handleSubmit((v) => {
          enregistrement.mutate(v)
        })}
      >
        {enregistrement.isError && !Object.keys(errors).length ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
        {ligne?.inscrit ? <Alert tone="info">Cet étudiant est déjà inscrit : seuls le département et la classe peuvent changer.</Alert> : null}
        <Input id="ine" label="INE" placeholder="N01234520231" disabled={ligne?.inscrit} error={errors.ine?.message} {...register('ine')} />
        <Input placeholder="prenom.nom@exemple.bf" id="email" type="email" label="Adresse e-mail" disabled={ligne?.inscrit} error={errors.email?.message} {...register('email')} />
        <Select
          id="departement_id"
          label="Département"
          placeholder="Choisir un département"
          options={enOptions(departements.data)}
          error={errors.departement_id?.message}
          {...register('departement_id', {
            onChange: () => {
              setValue('classe_id', '')
            },
          })}
        />
        <Select
          id="classe_id"
          label="Classe (facultatif)"
          placeholder={departementId ? 'Choisir une classe' : "Choisissez d'abord le département"}
          disabled={!departementId}
          options={enOptions(classes.data)}
          {...register('classe_id')}
        />
      </form>
    </Modal>
  )
}
