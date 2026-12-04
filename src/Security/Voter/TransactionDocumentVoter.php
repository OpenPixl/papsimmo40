<?php

namespace App\Security\Voter;

use App\Entity\Admin\Employed;
use App\Entity\Gestapp\Transaction;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Documents d'une transaction (promesse, acte, Tracfin, factures, annulation, avenants) :
 * réservés au collaborateur principal, aux collaborateurs associés et aux administrateurs.
 */
final class TransactionDocumentVoter extends Voter
{
    public const VIEW = 'TRANSACTION_DOCUMENT_VIEW';

    public function __construct(private AccessDecisionManagerInterface $decisionManager) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::VIEW === $attribute && $subject instanceof Transaction;
    }

    /** @param Transaction $subject */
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
        foreach ($subject->getAddCollTransacs() as $coll) {
            if ($this->isSame($coll->getRefemployed(), $user)) {
                return true;
            }
        }

        return false;
    }

    private function isSame(?Employed $a, Employed $b): bool
    {
        return null !== $a && $a->getId() === $b->getId();
    }
}
