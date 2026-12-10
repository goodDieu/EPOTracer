export const TON_ETAT = { DISPONIBLE: 'success', RESERVE: 'info', REMIS: 'violet', HORS_SERVICE: 'warning', REBUT: 'danger', SORTI: 'neutral' } as const
export const TON_LIGNE_REMISE = { A_VERIFIER: 'neutral', REMISE: 'success', MANQUANTE: 'danger', ACHAT_PERSONNEL: 'info', REMPLACEE: 'warning' } as const
export const TYPES_PIECE = [
  { value: 'CNIB', label: 'CNIB' },
  { value: 'CARTE_ETUDIANT', label: "Carte d'étudiant" },
  { value: 'PASSEPORT', label: 'Passeport' },
  { value: 'AUTRE', label: 'Autre pièce' },
]
export const TYPES_EMPLACEMENT = [
  { value: 'STOCK_COURANT', label: 'Stock courant' },
  { value: 'ENTREPOT_ANCIENS', label: 'Entrepôt des anciens projets' },
  { value: 'ATELIER', label: 'Atelier' },
]
export const ORIGINES = [
  { value: 'ACHAT_ECOLE', label: "Achat de l'école" },
  { value: 'DON', label: 'Don' },
  { value: 'RECUPERATION', label: 'Récupération' },
  { value: 'INVENTAIRE', label: 'Inventaire initial' },
]
export const ETATS_RESTITUTION = [
  { value: 'BON_ETAT', label: 'Bon état' },
  { value: 'ENDOMMAGE', label: 'Endommagé' },
  { value: 'MANQUANT', label: 'Manquant' },
  { value: 'CONSOMME', label: 'Consommé' },
  { value: 'CONSERVE_PAR_ETUDIANT', label: 'Conservé dans le prototype' },
]
export const DECISIONS_RESTITUTION = [
  { value: 'REINTEGRE', label: 'Réintégré au stock' },
  { value: 'PROTOTYPE_CONSERVE', label: 'Prototype conservé' },
  { value: 'REBUT', label: 'Mis au rebut' },
  { value: 'RENDU_PROPRIETAIRE', label: 'Rendu au propriétaire' },
]
