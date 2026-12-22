import { useSyncExternalStore } from 'react';

const sansAbonnement = () => () => {};

/**
 * Dit si l'écran peut lire les données enregistrées.
 *
 * Sur téléphone : toujours vrai.
 * Sur le web : la page est d'abord fabriquée par le serveur, qui n'a pas accès aux données
 * du navigateur. La réponse est donc « faux » pendant ce premier affichage, puis « vrai ».
 */
export function useEstPret(): boolean {
  return useSyncExternalStore(sansAbonnement, () => true, () => false);
}
