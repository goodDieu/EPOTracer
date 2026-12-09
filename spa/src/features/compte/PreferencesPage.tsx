import { useMutation, useQueryClient } from '@tanstack/react-query'
import { Bell, Languages, Monitor, Moon, PanelLeft, Rows3, Settings2, Sun } from 'lucide-react'
import { Card, CardBody, CardHeader, PageHeader, useToast } from '@/components/ui'
import { messageErreur } from '@/features/auth/errors'
import { ME_KEY, useUtilisateur } from '@/features/auth/hooks'
import type { Preferences, Utilisateur } from '@/features/auth/types'
import { cn } from '@/lib/cn'
import { compteApi } from './api'
import { PREFERENCES_DEFAUT } from './preferences'

function Choix<V extends string>({ nom, valeur, options, onChange }: { nom: string; valeur: V; options: { valeur: V; libelle: string; icone: React.ReactNode }[]; onChange: (v: V) => void }) {
  return (
    <div role="radiogroup" aria-label={nom} className="grid grid-cols-1 gap-2 sm:grid-cols-3">
      {options.map((o) => (
        <button
          key={o.valeur}
          type="button"
          role="radio"
          aria-checked={valeur === o.valeur}
          onClick={() => {
            onChange(o.valeur)
          }}
          className={cn(
            'flex min-h-12 items-center gap-2.5 rounded-xl border px-3 text-left text-sm font-bold',
            valeur === o.valeur ? 'border-forest bg-forest-soft text-forest' : 'border-border bg-surface text-fg-muted hover:bg-surface-muted hover:text-fg',
          )}
        >
          {o.icone}
          {o.libelle}
        </button>
      ))}
    </div>
  )
}

function Interrupteur({ id, libelle, aide, actif, onChange }: { id: string; libelle: string; aide: string; actif: boolean; onChange: (v: boolean) => void }) {
  return (
    <div className="flex items-start justify-between gap-4">
      <div>
        <p id={`${id}-libelle`} className="text-sm font-bold text-fg">
          {libelle}
        </p>
        <p className="text-xs text-fg-subtle">{aide}</p>
      </div>
      <button
        type="button"
        role="switch"
        aria-checked={actif}
        aria-labelledby={`${id}-libelle`}
        onClick={() => {
          onChange(!actif)
        }}
        className={cn('relative h-6 w-11 shrink-0 rounded-full transition-colors', actif ? 'bg-forest' : 'bg-surface-strong')}
      >
        <span aria-hidden className={cn('absolute top-0.5 size-5 rounded-full bg-white shadow transition-[left]', actif ? 'left-[22px]' : 'left-0.5')} />
      </button>
    </div>
  )
}

/** Préférences : thème, langue, densité, menu et notifications, conservés sur le serveur pour tous les appareils. */
export default function PreferencesPage() {
  const utilisateur = useUtilisateur()
  const toast = useToast()
  const client = useQueryClient()
  const p: Preferences = { ...PREFERENCES_DEFAUT, ...utilisateur.preferences }
  const enregistrement = useMutation({
    mutationFn: compteApi.enregistrerPreferences,
    onMutate: (v) => {
      client.setQueryData<Utilisateur>(ME_KEY, (u) => (u ? { ...u, preferences: { ...p, ...v } } : u))
    },
    onSuccess: () => {
      toast.show('Préférences enregistrées.', 'success')
    },
    onError: (e) => {
      toast.show(messageErreur(e), 'error')
      void client.invalidateQueries({ queryKey: ME_KEY })
    },
  })
  const changer = (v: Partial<Preferences>) => {
    enregistrement.mutate(v)
  }

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6">
      <PageHeader eyebrow="Compte" title="Préférences" description="Vos réglages vous suivent sur tous vos appareils." icon={<Settings2 aria-hidden className="size-5" />} />
      <Card>
        <CardHeader title="Apparence" icon={<Monitor aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          <div className="flex flex-col gap-5">
            <Choix
              nom="Thème"
              valeur={p.theme}
              onChange={(theme) => {
                changer({ theme })
              }}
              options={[
                { valeur: 'clair', libelle: 'Clair', icone: <Sun aria-hidden className="size-4" /> },
                { valeur: 'sombre', libelle: 'Sombre', icone: <Moon aria-hidden className="size-4" /> },
                { valeur: 'systeme', libelle: 'Comme le système', icone: <Monitor aria-hidden className="size-4" /> },
              ]}
            />
            <Choix
              nom="Densité"
              valeur={p.densite}
              onChange={(densite) => {
                changer({ densite })
              }}
              options={[
                { valeur: 'confortable', libelle: 'Confortable', icone: <Rows3 aria-hidden className="size-4" /> },
                { valeur: 'compacte', libelle: 'Compacte', icone: <Rows3 aria-hidden className="size-4 scale-y-75" /> },
              ]}
            />
            <Interrupteur
              id="pref-menu"
              libelle="Menu latéral replié"
              aide="Sur grand écran, n'afficher que les icônes du menu."
              actif={p.menu_replie}
              onChange={(menu_replie) => {
                changer({ menu_replie })
              }}
            />
          </div>
        </CardBody>
      </Card>
      <Card>
        <CardHeader title="Langue" icon={<Languages aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          <Choix
            nom="Langue"
            valeur={p.langue}
            onChange={(langue) => {
              changer({ langue })
            }}
            options={[{ valeur: 'fr', libelle: 'Français', icone: <Languages aria-hidden className="size-4" /> }]}
          />
          <p className="mt-2 text-xs text-fg-subtle">D'autres langues pourront être ajoutées : l'interface est prête pour la traduction.</p>
        </CardBody>
      </Card>
      <Card>
        <CardHeader title="Notifications" icon={<Bell aria-hidden className="size-4 text-forest" />} />
        <CardBody>
          <div className="flex flex-col gap-4">
            <Interrupteur
              id="pref-courriel"
              libelle="Recevoir aussi un courriel"
              aide="En plus de la cloche, pour les actions qui vous attendent."
              actif={p.notifications_courriel}
              onChange={(notifications_courriel) => {
                changer({ notifications_courriel })
              }}
            />
            <Interrupteur
              id="pref-son"
              libelle="Signal sonore"
              aide="Un son discret à l'arrivée d'une notification."
              actif={p.son_notifications}
              onChange={(son_notifications) => {
                changer({ son_notifications })
              }}
            />
          </div>
        </CardBody>
      </Card>
      <p className="flex items-center gap-2 text-xs text-fg-subtle">
        <PanelLeft aria-hidden className="size-4" />
        Les changements s'appliquent immédiatement.
      </p>
    </div>
  )
}
