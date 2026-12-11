import { api, requete, telecharger } from '@/lib/api'
import type { Page } from '@/lib/types'
import type { AnalyseImport, Archive, Option, PageBase, Ressource, RessourcesProjet, ValeursArchive } from './types'

interface Donnee<T> {
  data: T
}

/** Charge utile d'une fiche : champs vides retirés, listes nettoyées. */
export function charge(v: ValeursArchive): Record<string, unknown> {
  const texte = (x: string) => (x.trim() === '' ? null : x.trim())
  const liste = (l: string[]) => l.map((x) => x.trim()).filter(Boolean)
  return {
    departement_id: v.departement_id,
    filiere_id: v.filiere_id || null,
    classe: texte(v.classe),
    annee: v.annee.trim(),
    type_projet: v.type_projet || null,
    reference: texte(v.reference),
    titre: v.titre.trim(),
    resume: v.resume.trim(),
    objectifs: texte(v.objectifs),
    resultats: texte(v.resultats),
    etat_prototype: v.etat_prototype || null,
    difficultes: texte(v.difficultes),
    pistes_amelioration: texte(v.pistes_amelioration),
    mots_cles: liste(v.mots_cles),
    etudiants: liste(v.etudiants),
    encadrants: liste(v.encadrants),
    encadrants_comptes: v.encadrants_comptes,
    entreprise: texte(v.entreprise),
    materiel: liste(v.materiel).map((designation) => ({ designation })),
  }
}

function formulaireRessource(libelle: string, fichier: File | null, url: string): FormData {
  const corps = new FormData()
  corps.append('libelle', libelle)
  if (fichier) corps.append('fichier', fichier)
  else corps.append('url', url)
  return corps
}

export const anterieursApi = {
  base: (filtres: Record<string, string | number>) => api.get<PageBase>(`/base-connaissances${requete(filtres)}`),
  gestion: (filtres: Record<string, string | number>) => api.get<Page<Archive>>(`/projets-archives${requete(filtres)}`),
  lire: async (id: string) => (await api.get<Donnee<Archive>>(`/projets-archives/${id}`)).data,
  creer: async (v: ValeursArchive) => (await api.post<Donnee<Archive>>('/projets-archives', charge(v))).data,
  modifier: async (id: string, v: ValeursArchive) => (await api.put<Donnee<Archive>>(`/projets-archives/${id}`, charge(v))).data,
  publier: async (id: string, publie: boolean) => (await api.post<Donnee<Archive>>(`/projets-archives/${id}/publication`, { publie })).data,
  supprimer: (id: string) => api.delete<null>(`/projets-archives/${id}`),
  restaurer: async (id: string) => (await api.post<Donnee<Archive>>(`/projets-archives/${id}/restaurer`)).data,
  ajouterRessource: async (id: string, libelle: string, fichier: File | null, url: string) =>
    (await api.post<Donnee<Ressource>>(`/projets-archives/${id}/ressources`, formulaireRessource(libelle, fichier, url))).data,
  supprimerRessource: (id: string) => api.delete<null>(`/ressources-projets/${id}`),
  telechargerRessource: (r: Ressource) => telecharger(`/ressources-projets/${r.id}/telechargement`, r.libelle),
  modele: (format: 'xlsx' | 'csv' | 'json') => telecharger(`/projets-archives/modeles/${format}`, `modele-projets-anterieurs.${format}`),
  analyser: async (fichier: File) => {
    const corps = new FormData()
    corps.append('fichier', fichier)
    return (await api.post<Donnee<AnalyseImport>>('/projets-archives/imports', corps)).data
  },
  confirmer: (id: string) => api.post<{ message: string; data: { crees: number } }>(`/projets-archives/imports/${id}/confirmer`),
  enseignants: async (departement_id: string) => (await api.get<Donnee<Option[]>>(`/references/enseignants${requete({ departement_id })}`)).data,
  // Projets publiés d'EPOTracer : ressources et compléments de la base de connaissances.
  ressourcesProjet: async (id: string) => (await api.get<Donnee<RessourcesProjet>>(`/projets/${id}/ressources`)).data,
  ajouterRessourceProjet: async (id: string, libelle: string, fichier: File | null, url: string) =>
    (await api.post<Donnee<Ressource>>(`/projets/${id}/ressources`, formulaireRessource(libelle, fichier, url))).data,
  completerProjet: (id: string, difficultes: string, pistes: string) => api.put<{ message: string }>(`/projets/${id}/complement`, { difficultes: difficultes || null, pistes: pistes || null }),
}
