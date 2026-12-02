<?php

namespace App\Security\Voter;

use App\Entity\Admin\Employed;
use App\Entity\Gestapp\Customer;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Documents d'un client (pièce d'identité, Kbis) : réservés au collaborateur
 * rattaché au client, aux collaborateurs (principal ou associé) de l'une de
 * ses transactions, et aux administrateurs.
 */
final class CustomerDocumentVoter extends Voter
{
    public const VIEW = 'CUSTOMER_DOCUMENT_VIEW';

    public function __construct(private AccessDecisionManagerInterface $decisionManager) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Customer;
    }

    /** @param Customer $subject */
    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof Employed) {
            return false;
        }
        if ($this->decisionManager->decide($token, ['ROLE_ADMIN'])) {
            return true;
        }
        if ($this->isSame($subject->getRefEmployed(), $user)) {
            return true;
        }
        foreach ($subject->getTransactions() as $transaction) {
            if ($this->isSame($transaction->getRefEmployed(), $user)) {
                return true;
            }
            foreach ($transaction->getAddCollTransacs() as $coll) {
                if ($this->isSame($coll->getRefemployed(), $user)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isSame(?Employed $a, Employed $b): bool
    {
        return null !== $a && $a->getId() === $b->getId();
    }
}
