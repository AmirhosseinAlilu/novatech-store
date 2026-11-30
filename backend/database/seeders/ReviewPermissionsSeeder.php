<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * The moderation permissions — who may approve reviews, answer questions,
 * and moderate either.
 *
 * Idempotent: `firstOrCreate` on the permissions and `syncWithoutDetaching`
 * on the assignments mean a re-seed is a no-op, not a duplicate.
 *
 * The map is the spec's: Admin gets all three (and every future permission
 * via hasPermission's role bypass); Support gets all three; Product Manager
 * (a dedicated role for the admin tooling Phase 12 builds on) gets
 * `questions.answer` only; Customer gets none.
 */
final class ReviewPermissionsSeeder extends Seeder
{
    /** @var list<string> */
    public const NAMES = [
        'reviews.moderate',
        'questions.moderate',
        'questions.answer',
    ];

    public function run(): void
    {
        $permissions = [];
        foreach (self::NAMES as $name) {
            $permissions[$name] = Permission::firstOrCreate(['name' => $name]);
        }

        $all = array_map(fn (Permission $p) => $p->id, $permissions);
        $answerOnly = [$permissions['questions.answer']->id];

        User::whereIn('role', [UserRole::Admin->value, UserRole::Support->value])
            ->get()
            ->each(fn (User $user) => $user->permissions()->syncWithoutDetaching($all));

        // Product Manager — the role whose only moderation power is
        // answering questions. A dedicated seeded user so the matrix is
        // testable without depending on which seeded staff exist.
        $productManager = User::where('email', 'product.manager@example.com')->first();
        if ($productManager !== null) {
            $productManager->permissions()->syncWithoutDetaching($answerOnly);
        }
    }
}
