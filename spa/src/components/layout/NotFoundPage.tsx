import { MapPinOff } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { EmptyState } from '@/components/ui'

export function NotFoundPage() {
  const { t } = useTranslation()

  return (
    <div className="flex min-h-screen items-center justify-center p-6">
      <EmptyState
        icon={<MapPinOff aria-hidden className="size-7" />}
        title={t('introuvable.titre')}
        description={t('introuvable.description')}
        action={
          <Link to="/" className="text-sm font-medium text-forest hover:underline">
            {t('introuvable.action')}
          </Link>
        }
      />
    </div>
  )
}
