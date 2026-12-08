import { Construction } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Card, EmptyState } from '@/components/ui'

export function ComingSoonPage() {
  const { t } = useTranslation()

  return (
    <Card>
      <EmptyState icon={<Construction aria-hidden className="size-7" />} title={t('bientot.titre')} description={t('bientot.description')} />
    </Card>
  )
}
