import { Select } from '@/components/ui'
import { enOptions, useClassesOptions, useDepartementsOptions, useFilieresOptions } from '../hooks'

export interface Rattachement {
  departement_id: string
  filiere_id: string
  classe_id: string
}

interface ChampsRattachementProps {
  valeur: Rattachement
  onChange: (valeur: Rattachement) => void
  erreurs?: Partial<Record<keyof Rattachement, string | undefined>>
  /** Préfixe des identifiants HTML (plusieurs formulaires sur une page). */
  prefixe?: string
  /** Département obligatoire (enseignant) : libellé sans « facultatif ». */
  departementObligatoire?: boolean
  /** Afficher la classe (étudiant, liste officielle). */
  avecClasse?: boolean
  /** Mention ajoutée aux libellés facultatifs. */
  facultatif?: boolean
}

/**
 * Sélection en cascade Département → Filière → Classe : chaque niveau dépend du précédent,
 * et changer un niveau vide les suivants (une classe n'existe que dans sa filière).
 */
export function ChampsRattachement({ valeur, onChange, erreurs = {}, prefixe = '', departementObligatoire = false, avecClasse = true, facultatif = true }: ChampsRattachementProps) {
  const departements = useDepartementsOptions()
  const filieres = useFilieresOptions(valeur.departement_id || undefined)
  const classes = useClassesOptions(undefined, valeur.filiere_id || undefined)
  const mention = (obligatoire: boolean) => (facultatif && !obligatoire ? ' (facultatif)' : '')

  return (
    <>
      <Select
        id={`${prefixe}departement_id`}
        label={`Département${mention(departementObligatoire)}`}
        placeholder="Choisir un département"
        options={enOptions(departements.data)}
        value={valeur.departement_id}
        error={erreurs.departement_id}
        onChange={(e) => {
          onChange({ departement_id: e.target.value, filiere_id: '', classe_id: '' })
        }}
      />
      <Select
        id={`${prefixe}filiere_id`}
        label={`Filière${mention(false)}`}
        placeholder={valeur.departement_id ? 'Choisir une filière' : "Choisissez d'abord le département"}
        options={enOptions(filieres.data)}
        value={valeur.filiere_id}
        disabled={!valeur.departement_id}
        error={erreurs.filiere_id}
        hint={valeur.departement_id && filieres.data?.length === 0 ? "Ce département n'a pas encore de filière." : undefined}
        onChange={(e) => {
          onChange({ ...valeur, filiere_id: e.target.value, classe_id: '' })
        }}
      />
      {avecClasse ? (
        <Select
          id={`${prefixe}classe_id`}
          label={`Classe${mention(false)}`}
          placeholder={valeur.filiere_id ? 'Choisir une classe' : "Choisissez d'abord la filière"}
          options={enOptions(classes.data)}
          value={valeur.classe_id}
          disabled={!valeur.filiere_id}
          error={erreurs.classe_id}
          hint={valeur.filiere_id && classes.data?.length === 0 ? "Cette filière n'a pas encore de classe." : undefined}
          onChange={(e) => {
            onChange({ ...valeur, classe_id: e.target.value })
          }}
        />
      ) : null}
    </>
  )
}
