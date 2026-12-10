import { z } from 'zod'

const liste = (libelle: string) => z.array(z.string()).refine((l) => l.filter((e) => e.trim() !== '').length >= 2, { error: `Ajoutez au moins deux ${libelle}.` })

/** Mêmes règles que l'API pour qu'une fiche puisse être prévisualisée puis soumise. */
export const ficheCompleteSchema = z.object({
  titre: z.string().trim().min(3, { error: 'Renseignez le titre du projet.' }),
  description: z.string().trim().min(1, { error: 'Renseignez la description du projet.' }),
  objectif_general: z.string().trim().min(1, { error: "Renseignez l'objectif général." }),
  objectifs_specifiques: liste('objectifs spécifiques'),
  taches: liste('tâches à réaliser'),
  mots_cles: liste('mots clés'),
  niveau_etude: z.string().min(1, { error: "Choisissez le niveau d'étude requis." }),
  bibliographies: liste('références bibliographiques'),
})

export type ErreursFiche = Partial<Record<keyof z.infer<typeof ficheCompleteSchema> | 'departement_id' | 'filiere_id', string>>

/** Les sujets proposés par une entreprise n'exigent pas de bibliographie. */
export function erreursFiche(valeurs: unknown, { bibliographieFacultative = false }: { bibliographieFacultative?: boolean } = {}): ErreursFiche {
  const resultat = ficheCompleteSchema.safeParse(valeurs)
  if (resultat.success) return {}
  const erreurs: ErreursFiche = {}
  for (const probleme of resultat.error.issues) {
    const cle = probleme.path[0] as keyof ErreursFiche | undefined
    if (cle && !erreurs[cle]) erreurs[cle] = probleme.message
  }
  if (bibliographieFacultative) delete erreurs.bibliographies
  return erreurs
}
