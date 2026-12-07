<?php

namespace App\Policies;

use App\Enums\TenantPermission;
use App\Models\Quiz;
use App\Models\Tenant;
use App\Models\User;

/**
 * Le jeu de questions vit dans la base du locataire : un jeu resolu ne peut venir d'aucune autre
 * organisation. Deux permissions : preparer les questions, animer la partie.
 */
class QuizPolicy
{
    /**
     * Determine whether the user can open the quiz screens at all.
     */
    public function view(User $user, Tenant $tenant): bool
    {
        return $this->manage($user, $tenant) || $this->host($user, $tenant);
    }

    /**
     * Determine whether the user can write, import and delete questions.
     */
    public function manage(User $user, Tenant $tenant): bool
    {
        return $user->hasTenantPermission($tenant, TenantPermission::QuizManage);
    }

    /**
     * Determine whether the user can run the game : screen, draws, prizes, players.
     */
    public function host(User $user, Tenant $tenant): bool
    {
        return $user->hasTenantPermission($tenant, TenantPermission::QuizHost);
    }
}
