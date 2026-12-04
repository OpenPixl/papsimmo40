<?php

namespace App\Service;

use App\Entity\Gestapp\Customer;

/**
 * Noms possibles du dossier d'un client sous customer_ci_directory (private/customer) :
 * les 3 conventions existantes (fiche client, fiche pro, dépôt depuis une transaction).
 */
final class CustomerDocumentDirectories
{
    /** @return string[] */
    public function candidates(Customer $customer): array
    {
        $dirs = [
            $customer->getSlug().'_'.$customer->getId(),
            $customer->getSlugStructure().'_'.$customer->getId(),
            $customer->getLastName().'_'.$customer->getFirstName(),
        ];

        // Les valeurs viennent de la base : on écarte tout ce qui ressemble à un chemin
        return array_values(array_unique(array_filter($dirs,
            static fn (string $d) => '' !== trim($d, '_') && !str_contains($d, '/') && !str_contains($d, '..'))));
    }
}
