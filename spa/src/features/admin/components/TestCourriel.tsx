import { useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Inbox, MailCheck, RotateCcw, Send } from 'lucide-react'
import { Alert, Button, Card, CardBody, CardHeader, Input } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { formatDateHeure } from '@/lib/format'
import { adminApi } from '../api'

/** Configuration d'envoi des e-mails (sans secret) et envoi d'un e-mail de test. */
export function TestCourriel() {
  const [destinataire, setDestinataire] = useState('')
  const configuration = useQuery({ queryKey: ['admin', 'courriel'], queryFn: () => adminApi.configurationCourriel() })
  const client = useQueryClient()
  const test = useMutation({ mutationFn: (adresse: string) => adminApi.testerCourriel(adresse) })
  const relance = useMutation({
    mutationFn: () => adminApi.relancerCourriels(),
    onSuccess: () => void client.invalidateQueries({ queryKey: ['admin', 'courriel'] }),
  })
  const c = configuration.data

  return (
    <Card>
      <CardHeader title="Tester l'envoi d'e-mail" icon={<MailCheck aria-hidden className="size-4 text-forest" />} />
      <CardBody className="flex flex-col gap-4">
        {c ? (
          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
            <dt className="text-fg-muted">Service</dt>
            <dd className="font-semibold">{c.service === 'smtp' ? `SMTP · ${c.hote ?? ''}:${c.port ?? ''}` : c.service === 'brevo' ? 'API Brevo (HTTPS)' : c.service}</dd>
            {c.service === 'smtp' || c.service === 'brevo' ? (
              <>
                <dt className="text-fg-muted">Chiffrement</dt>
                <dd>{c.chiffrement}</dd>
                <dt className="text-fg-muted">{c.service === 'brevo' ? 'Clé API' : 'Identifiants'}</dt>
                <dd>{c.identifiant_renseigne && c.cle_renseignee ? 'renseignés' : 'incomplets'}</dd>
              </>
            ) : null}
            <dt className="text-fg-muted">Expéditeur</dt>
            <dd className="break-all">
              {c.nom_expediteur} &lt;{c.expediteur}&gt;
            </dd>
          </dl>
        ) : configuration.isError ? (
          <Alert tone="danger">{messageErreur(configuration.error)}</Alert>
        ) : null}
        {c ? (
          <div className="flex flex-col gap-2 rounded-xl border border-border p-3 text-sm">
            <p className="flex items-center gap-2 font-semibold text-fg">
              <Inbox aria-hidden className="size-4 text-forest" /> File d&apos;envoi
            </p>
            <p className="text-fg-muted">
              {c.file.en_attente} en attente · {c.file.echecs} en échec
            </p>
            {c.file.actif ? (
              <p className="text-success">
                Les e-mails sont traités{c.file.dernier_passage ? ` (dernier passage le ${formatDateHeure(c.file.dernier_passage)})` : ''}.
              </p>
            ) : (
              <Alert tone="warning">
                Le traitement des e-mails ne s&apos;est pas manifesté depuis plus de 5 minutes : les e-mails restent en attente. Vérifiez les journaux du serveur (« file-attente »).
              </Alert>
            )}
            {c.file.derniere_erreur ? (
              <p className="text-xs break-words text-danger">
                Dernier échec{c.file.dernier_echec ? ` (${formatDateHeure(c.file.dernier_echec)})` : ''} : {c.file.derniere_erreur}
              </p>
            ) : null}
            {c.file.echecs > 0 ? (
              <Button
                size="sm"
                variant="secondary"
                loading={relance.isPending}
                icon={<RotateCcw aria-hidden className="size-4" />}
                onClick={() => {
                  relance.mutate()
                }}
              >
                Relancer les envois en échec
              </Button>
            ) : null}
            {relance.data ? <p className="text-xs text-fg-muted">{relance.data.message}</p> : null}
          </div>
        ) : null}
        {c && !c.envoi_reel ? (
          <Alert tone="warning">Les e-mails ne partent pas réellement : ils sont écrits dans le journal de l'API. Configurez Brevo dans le fichier .env (voir le README).</Alert>
        ) : null}
        <form
          noValidate
          className="flex flex-col gap-3"
          onSubmit={(e) => {
            e.preventDefault()
            test.mutate(destinataire.trim())
          }}
        >
          <Input
            id="destinataire-test"
            type="email"
            label="Adresse de réception"
            placeholder="ex. vous@exemple.bf"
            value={destinataire}
            onChange={(e) => {
              setDestinataire(e.target.value)
            }}
          />
          <Button type="submit" variant="secondary" disabled={!destinataire.trim()} loading={test.isPending} icon={<Send aria-hidden className="size-4" />}>
            Envoyer un e-mail de test
          </Button>
        </form>
        {test.isError ? <Alert tone="danger">{messageErreur(test.error)}</Alert> : null}
        {test.data ? (
          <Alert tone={test.data.envoye ? 'success' : 'danger'} title={test.data.envoye ? 'E-mail envoyé' : "Échec de l'envoi"}>
            {test.data.message}
            {test.data.conseil ? <span className="mt-1 block">{test.data.conseil}</span> : null}
          </Alert>
        ) : null}
      </CardBody>
    </Card>
  )
}
