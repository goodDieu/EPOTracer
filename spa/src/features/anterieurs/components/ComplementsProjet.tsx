import { useState } from 'react'
import { useMutation, useQuery } from '@tanstack/react-query'
import { Library, Save } from 'lucide-react'
import { Alert, Button, Card, CardBody, CardHeader, Textarea, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { anterieursApi } from '../api'
import { Ressources } from './Ressources'

/**
 * Base de connaissances d'un projet publié d'EPOTracer : ressources (fichiers, liens) et compléments
 * (difficultés, pistes) ajoutés par l'encadrement, le chef de département ou l'administration.
 */
export function ComplementsProjet({ projetId }: { projetId: string }) {
  const donnees = useQuery({ queryKey: ['projets', projetId, 'ressources'], queryFn: () => anterieursApi.ressourcesProjet(projetId) })
  if (!donnees.data) return null
  const d = donnees.data

  return (
    <Card>
      <CardHeader
        title="Base de connaissances"
        description="Ressources et conseils pour les équipes qui reprendront ce projet."
        icon={<Library aria-hidden className="size-4 text-forest" />}
      />
      <CardBody className="flex flex-col gap-5">
        <Ressources
          ressources={d.ressources}
          peutAjouter={d.peut_completer}
          ajouter={(libelle, fichier, url) => anterieursApi.ajouterRessourceProjet(projetId, libelle, fichier, url)}
          onChange={() => void donnees.refetch()}
        />
        {d.peut_completer ? (
          <Formulaire projetId={projetId} difficultes={d.difficultes_complement ?? ''} pistes={d.pistes_complement ?? ''} />
        ) : d.difficultes_complement || d.pistes_complement ? (
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2 text-[0.88rem]">
            {d.difficultes_complement ? (
              <div>
                <h3 className="mb-1 text-xs font-bold tracking-wide text-fg-muted uppercase">Difficultés (encadrement)</h3>
                <p className="whitespace-pre-line">{d.difficultes_complement}</p>
              </div>
            ) : null}
            {d.pistes_complement ? (
              <div>
                <h3 className="mb-1 text-xs font-bold tracking-wide text-fg-muted uppercase">Pistes d’amélioration (encadrement)</h3>
                <p className="whitespace-pre-line">{d.pistes_complement}</p>
              </div>
            ) : null}
          </div>
        ) : null}
      </CardBody>
    </Card>
  )
}

function Formulaire({ projetId, difficultes: initialesD, pistes: initialesP }: { projetId: string; difficultes: string; pistes: string }) {
  const toast = useToast()
  const [difficultes, setDifficultes] = useState(initialesD)
  const [pistes, setPistes] = useState(initialesP)
  const enregistrement = useMutation({
    mutationFn: () => anterieursApi.completerProjet(projetId, difficultes.trim(), pistes.trim()),
    onSuccess: (r) => {
      toast.show(r.message, 'success')
    },
  })

  return (
    <form
      className="flex flex-col gap-3"
      onSubmit={(e) => {
        e.preventDefault()
        enregistrement.mutate()
      }}
    >
      <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
        <Textarea
          id="complement-difficultes"
          label="Difficultés rencontrées (encadrement)"
          rows={3}
          placeholder="ex. Calibrage des capteurs plus long que prévu."
          value={difficultes}
          onChange={(e) => {
            setDifficultes(e.target.value)
          }}
        />
        <Textarea
          id="complement-pistes"
          label="Pistes d’amélioration (encadrement)"
          rows={3}
          placeholder="ex. Prévoir un boîtier étanche."
          value={pistes}
          onChange={(e) => {
            setPistes(e.target.value)
          }}
        />
      </div>
      {enregistrement.isError ? <Alert tone="danger">{messageErreur(enregistrement.error)}</Alert> : null}
      <div>
        <Button type="submit" variant="secondary" loading={enregistrement.isPending} icon={<Save aria-hidden className="size-4" />}>
          Enregistrer les compléments
        </Button>
      </div>
    </form>
  )
}
