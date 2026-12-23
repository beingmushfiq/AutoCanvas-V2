import { FlaskConical } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { Button } from '../../components/ui/Button.tsx'
import { useSignOut } from '../auth/session.ts'
import { hoursLeft } from './demoApi.ts'

/** Slim bar across a demo workspace: what this is, how long it lasts, and the way to keep going. */
export function DemoBar({ expiresAt }: { expiresAt: string }) {
  const { t } = useTranslation()
  const signOut = useSignOut()
  const navigate = useNavigate()
  const [leaving, setLeaving] = useState(false)
  const [hours] = useState(() => hoursLeft(expiresAt))

  return (
    <div className="flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-b border-border bg-fg px-4 py-1.5 text-[13px] text-canvas">
      <span className="inline-flex items-center gap-1.5">
        <FlaskConical aria-hidden className="size-3.5" />
        {t('demo.bar.label', { count: hours })}
      </span>
      <Button
        size="sm"
        className="h-6 border-transparent bg-canvas px-2.5 text-[12px] text-fg hover:bg-canvas/90"
        loading={leaving}
        onClick={async () => {
          setLeaving(true)
          await signOut().catch(() => undefined)
          await navigate('/sign-up')
        }}
      >
        {t('demo.bar.cta')}
      </Button>
    </div>
  )
}
