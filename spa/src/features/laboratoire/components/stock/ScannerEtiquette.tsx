import { useEffect, useRef, useState } from 'react'
import type { DecodeHintType as TypeIndice } from '@zxing/library'
import { Camera, Flashlight, FlashlightOff } from 'lucide-react'
import { Alert, Button, Modal } from '@/components/ui'
import { identifiantDepuisLecture } from './lectureEtiquette'

interface Props {
  onLu: (identifiant: string) => void
  onClose: () => void
}

type Etat = { type: 'demarrage' } | { type: 'actif' } | { type: 'erreur'; message: string }

interface DetecteurNatif {
  detect: (source: HTMLVideoElement) => Promise<{ rawValue: string }[]>
}
type ConstructeurDetecteur = new (options: { formats: string[] }) => DetecteurNatif

const FORMATS = ['qr_code', 'code_128']

function messageCamera(erreur: unknown): string {
  const nom = erreur instanceof DOMException ? erreur.name : ''
  if (!window.isSecureContext) return "La caméra n'est disponible que sur une adresse sécurisée (https)."
  if (nom === 'NotAllowedError' || nom === 'SecurityError') return "L'accès à la caméra a été refusé. Autorisez-le dans les réglages du navigateur, ou saisissez l'identifiant."
  if (nom === 'NotFoundError' || nom === 'OverconstrainedError') return "Aucune caméra n'a été trouvée sur cet appareil. Saisissez l'identifiant ou utilisez la douchette."
  if (nom === 'NotReadableError') return 'La caméra est déjà utilisée par une autre application.'

  return "La caméra n'a pas pu démarrer. Saisissez l'identifiant ou utilisez la douchette."
}

/**
 * Lecture d'une étiquette par la caméra (téléphone ou ordinateur) : QR code ou Code 128.
 * Détecteur natif du navigateur quand il existe, sinon la bibliothèque ZXing (chargée à la demande).
 * La caméra arrière est préférée ; la lampe est proposée si l'appareil la gère.
 */
export function ScannerEtiquette({ onLu, onClose }: Props) {
  const video = useRef<HTMLVideoElement>(null)
  const [etat, setEtat] = useState<Etat>({ type: 'demarrage' })
  const [lampe, setLampe] = useState<{ disponible: boolean; allumee: boolean }>({ disponible: false, allumee: false })
  const piste = useRef<MediaStreamTrack | null>(null)
  const lu = useRef(onLu)

  useEffect(() => {
    lu.current = onLu
  }, [onLu])

  useEffect(() => {
    let arrete = false
    // Lu après chaque attente : la fermeture peut survenir pendant le chargement de la caméra.
    const estArrete = () => arrete
    let flux: MediaStream | null = null
    let minuteur: number | undefined
    let arreterZxing: (() => void) | undefined

    const terminer = (texte: string) => {
      const identifiant = identifiantDepuisLecture(texte)
      if (identifiant === '' || arrete) return
      arrete = true
      lu.current(identifiant)
    }

    const demarrer = async () => {
      try {
        if (!window.isSecureContext || !('mediaDevices' in navigator)) throw new DOMException('', 'SecurityError')
        flux = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false })
        if (estArrete()) {
          flux.getTracks().forEach((t) => {
            t.stop()
          })
          return
        }
        const element = video.current
        if (!element) return
        element.srcObject = flux
        await element.play()
        piste.current = flux.getVideoTracks()[0] ?? null
        // « torch » n'existe pas dans les types DOM standards : lecture prudente.
        const capacites: object = piste.current?.getCapabilities() ?? {}
        setLampe({ disponible: 'torch' in capacites && capacites.torch === true, allumee: false })
        setEtat({ type: 'actif' })

        const Natif = (window as unknown as { BarcodeDetector?: ConstructeurDetecteur & { getSupportedFormats?: () => Promise<string[]> } }).BarcodeDetector
        const formatsNatifs = Natif?.getSupportedFormats ? await Natif.getSupportedFormats() : []
        if (Natif && FORMATS.every((f) => formatsNatifs.includes(f))) {
          const detecteur = new Natif({ formats: FORMATS })
          const boucle = async () => {
            if (arrete) return
            try {
              const codes = await detecteur.detect(element)
              if (codes[0]?.rawValue) {
                terminer(codes[0].rawValue)
                return
              }
            } catch {
              // Image pas encore prête : on réessaie.
            }
            minuteur = window.setTimeout(() => void boucle(), 200)
          }
          void boucle()

          return
        }

        const { BrowserMultiFormatReader } = await import('@zxing/browser')
        const { BarcodeFormat, DecodeHintType } = await import('@zxing/library')
        const indices = new Map<TypeIndice, unknown>([
          [DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.QR_CODE, BarcodeFormat.CODE_128]],
          [DecodeHintType.TRY_HARDER, true],
        ])
        const lecteur = new BrowserMultiFormatReader(indices)
        const controles = await lecteur.decodeFromVideoElement(element, (resultat) => {
          if (resultat) terminer(resultat.getText())
        })
        arreterZxing = () => {
          controles.stop()
        }
        if (estArrete()) arreterZxing()
      } catch (erreur) {
        if (!estArrete()) setEtat({ type: 'erreur', message: messageCamera(erreur) })
      }
    }

    void demarrer()

    return () => {
      arrete = true
      window.clearTimeout(minuteur)
      arreterZxing?.()
      flux?.getTracks().forEach((t) => {
        t.stop()
      })
      piste.current = null
    }
  }, [])

  const basculerLampe = async () => {
    const allumee = !lampe.allumee
    try {
      await piste.current?.applyConstraints({ advanced: [{ torch: allumee } as MediaTrackConstraintSet] })
      setLampe({ disponible: true, allumee })
    } catch {
      setLampe({ disponible: false, allumee: false })
    }
  }

  return (
    <Modal open title="Scanner une étiquette" onClose={onClose}>
      <div className="flex flex-col gap-3">
        {etat.type === 'erreur' ? (
          <Alert tone="warning">{etat.message}</Alert>
        ) : (
          <>
            <div className="relative overflow-hidden rounded-xl bg-black">
              <video ref={video} className="aspect-[4/3] w-full object-cover" muted playsInline aria-label="Image de la caméra" />
              <div aria-hidden className="pointer-events-none absolute inset-[18%] rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.35)]" />
            </div>
            <p className="flex items-center gap-2 text-sm text-fg-muted" role="status">
              <Camera aria-hidden className="size-4" />
              {etat.type === 'demarrage' ? 'Démarrage de la caméra…' : 'Placez le QR code ou le code-barres de l’étiquette dans le cadre.'}
            </p>
          </>
        )}
        <div className="flex flex-wrap justify-end gap-2">
          {lampe.disponible ? (
            <Button
              variant="secondary"
              icon={lampe.allumee ? <FlashlightOff aria-hidden className="size-4" /> : <Flashlight aria-hidden className="size-4" />}
              onClick={() => void basculerLampe()}
            >
              {lampe.allumee ? 'Éteindre la lampe' : 'Allumer la lampe'}
            </Button>
          ) : null}
          <Button variant="secondary" onClick={onClose}>
            Fermer
          </Button>
        </div>
      </div>
    </Modal>
  )
}
