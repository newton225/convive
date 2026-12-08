<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Une carte fictive d'une partie d'essai : un nom invente, un code a QR et l'entree simulee. Aucune
 * inscription, aucun billet reel derriere elle. Vit dans la base du locataire et disparait avec l'essai.
 *
 * @property int $id
 * @property int $quiz_id
 * @property string $name
 * @property string $code
 * @property Carbon|null $entered_at
 */
#[Fillable(['quiz_id', 'name', 'code', 'entered_at'])]
class QuizRehearsalCard extends Model
{
    protected $dateFormat = 'Y-m-d H:i:s';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['entered_at' => 'datetime'];
    }
}
