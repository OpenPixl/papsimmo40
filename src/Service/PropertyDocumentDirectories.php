<?php

namespace App\Service;

use App\Entity\Gestapp\Property;

/**
 * Noms possibles du dossier d'un bien sous property_doc_directory (private/properties).
 * Les conventions de nommage coexistent dans le code : PropertyService::getDir, ref avec « / » remplacé,
 * ref suivie d'un « - », pathDir des avenants.
 */
final class PropertyDocumentDirectories
{
    public function __construct(private readonly PropertyService $propertyService)
    {
    }

    /** @return string[] */
    public function candidates(Property $property, ?string $extraDir = null): array
    {
        $ref = str_replace('/', '-', (string) $property->getRef());
        // « {ref}- » : dossier créé à tort par l'ancien calcul d'AnnulationController (corrigé)
        $dirs = [$ref, $ref.'-'];
        try {
            array_unshift($dirs, $this->propertyService->getDir($property));
        } catch (\Throwable) {
            // ref ou refnumdate dans un ancien format : on se rabat sur les autres conventions
        }
        if ($extraDir) {
            $dirs[] = trim(preg_replace('#/?documents/?$#', '', $extraDir), '/');
        }

        // Les valeurs viennent de la base : on écarte tout ce qui ressemble à un chemin
        return array_values(array_unique(array_filter($dirs,
            static fn (string $d) => '' !== trim($d, '-') && !str_contains($d, '/') && !str_contains($d, '..'))));
    }
}
