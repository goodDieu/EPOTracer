import { useQuery } from '@tanstack/react-query'
import { api } from '@/lib/api'
import { NIVEAUX, type ValeursFiche } from '../types'

interface EtablissementFiche {
  nom: string
  ministere: string | null
  secretariat: string | null
  direction: string | null
  direction_adjointe: string | null
  pays: string
  devise: string | null
  logo_url: string | null
  annee_ouverte: string | null
}

interface FichePreviewProps {
  valeurs: ValeursFiche
  auteurs: string[]
  institut: string | null
  filiere: string | null
}

/** Aperçu de la fiche, mis en page comme le modèle Word officiel (IGIT). */
export function FichePreview({ valeurs, auteurs, institut, filiere }: FichePreviewProps) {
  const etablissement = useQuery({
    queryKey: ['etablissement', 'public'],
    queryFn: async () => (await api.get<{ data: EtablissementFiche }>('/etablissement')).data,
    staleTime: 10 * 60_000,
  })
  const e = etablissement.data
  const gauche = [e?.ministere?.toUpperCase(), e?.secretariat, e?.nom, e?.direction, e?.direction_adjointe, institut].filter(Boolean)
  const niveau = NIVEAUX.find((n) => n.value === valeurs.niveau_etude)?.label ?? ''
  const elements = (liste: string[]) => liste.filter((x) => x.trim() !== '')

  return (
    <article aria-label="Aperçu de la fiche de projet" className="mx-auto max-w-[800px] bg-white px-10 py-9 font-serif text-[15px] leading-relaxed text-[#111] shadow-card">
      <header className="grid grid-cols-[46%_18%_36%] items-start text-center text-[11px] font-bold">
        <div className="flex flex-col">
          {gauche.map((ligne, i) => (
            <span key={i}>
              {i > 0 ? <span className="block font-normal tracking-widest">------------</span> : null}
              {ligne}
            </span>
          ))}
        </div>
        <div className="flex justify-center">
          <img src={e?.logo_url ?? '/logo_epo.jpeg'} alt="" className="size-20 object-contain" />
        </div>
        <div className="flex flex-col">
          <span>{(e?.pays ?? 'Burkina Faso').toUpperCase()}</span>
          <span className="font-normal">…………</span>
          <span>{e?.devise ?? 'Unité - Progrès - Justice'}</span>
          {e?.annee_ouverte ? <span className="mt-4 text-[12px]">Année universitaire {e.annee_ouverte.replace('-', ' – ')}</span> : null}
        </div>
      </header>

      <p className="mt-7 mb-6 text-center text-[18px] font-bold">{valeurs.type_projet === 'PFE' ? 'PROJET DE FIN D’ÉTUDES (PFE)' : 'PROJET DE FIN D’ANNÉE (PFA)'}</p>

      <p className="text-justify text-[17px] font-bold">Titre du projet : {valeurs.titre}</p>
      <p className="text-justify text-[17px] font-bold">Auteur (s) : {auteurs.join(', ')}</p>
      <p className="text-justify text-[17px] font-bold">Type de projet : {valeurs.nature === 'ENTREPRISE' ? 'Projet entreprise' : 'Projet académique'}</p>

      <p className="mt-4 text-[17px] font-bold">Résumé succinct</p>
      <h3 className="mt-3 text-center text-[17px] font-bold">Description du projet</h3>
      <p className="text-justify whitespace-pre-line">{valeurs.description}</p>
      <h3 className="mt-3 text-center text-[17px] font-bold">Objectif général</h3>
      <p className="text-justify whitespace-pre-line">{valeurs.objectif_general}</p>
      <h3 className="mt-3 text-center text-[17px] font-bold">Objectifs spécifiques</h3>
      <ul className="ml-6 list-disc">
        {elements(valeurs.objectifs_specifiques).map((o, i) => (
          <li key={i} className="text-justify">
            {o}
          </li>
        ))}
      </ul>
      <h3 className="mt-3 text-center text-[17px] font-bold">Tâches à réaliser</h3>
      <ul className="ml-6 list-disc">
        {elements(valeurs.taches).map((t, i) => (
          <li key={i} className="text-justify">
            {t}
          </li>
        ))}
      </ul>

      <p className="mt-4 text-[17px] font-bold">Mots clés :</p>
      <p>{elements(valeurs.mots_cles).join(' ; ')}</p>
      <p className="mt-4 text-[17px] font-bold">Niveau d’étude requis :</p>
      <p>{niveau}</p>
      <p className="mt-4 text-[17px] font-bold">Profil cherché (ou Filière concernée) :</p>
      <p>
        {filiere}
        {valeurs.competences ? ` (${valeurs.competences})` : ''}
      </p>
      <p className="mt-4 text-[17px] font-bold">Bibliographies :</p>
      {elements(valeurs.bibliographies).map((b, i) => (
        <p key={i} className="text-justify">
          [{i + 1}] {b}
        </p>
      ))}
    </article>
  )
}
