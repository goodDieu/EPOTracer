import { useQuery } from '@tanstack/react-query'
import { MonitorPlay } from 'lucide-react'
import { api } from '@/lib/api'

interface CompteDemo {
  role: string
  email: string
}

/**
 * Mode démonstration (jury) : comptes de démo de chaque acteur. Un clic remplit l'adresse ;
 * le mot de passe commun est donné à l'oral, jamais affiché.
 */
export function ComptesDemo({ onChoisir }: { onChoisir: (email: string) => void }) {
  const etablissement = useQuery({
    queryKey: ['etablissement', 'public'],
    queryFn: async () => (await api.get<{ data: { comptes_demo?: CompteDemo[] } }>('/etablissement')).data,
    staleTime: 10 * 60_000,
    retry: false,
  })
  const comptes = etablissement.data?.comptes_demo ?? []
  if (comptes.length === 0) return null

  return (
    <details className="mt-5 rounded-xl border border-border bg-surface-soft p-3 text-sm">
      <summary className="flex cursor-pointer items-center gap-2 font-bold text-fg">
        <MonitorPlay aria-hidden className="size-4 text-forest" /> Comptes de démonstration
      </summary>
      <ul className="mt-3 flex flex-col gap-1.5">
        {comptes.map((c) => (
          <li key={c.email}>
            <button
              type="button"
              className="flex w-full flex-col rounded-lg px-2 py-1.5 text-left hover:bg-forest-soft"
              onClick={() => {
                onChoisir(c.email)
              }}
            >
              <span className="font-semibold text-fg">{c.role}</span>
              <span className="text-xs break-all text-fg-muted">{c.email}</span>
            </button>
          </li>
        ))}
      </ul>
    </details>
  )
}
