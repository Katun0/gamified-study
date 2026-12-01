<?php

namespace App\Social;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class Friendships
{
    public function __construct(private Connection $db) {}

    public function people(int $viewer, string $query, int $after): array
    {
        // Escape LIKE metacharacters so a search is always literal.
        $query = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($query)));
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
SELECT u.id, u.name, f.status, f.requester_id
FROM "user" u
LEFT JOIN friendships f ON f.user_low_id = LEAST(u.id, :viewer) AND f.user_high_id = GREATEST(u.id, :viewer)
WHERE u.id <> :viewer AND u.id > :after AND LOWER(u.name) LIKE :query ESCAPE '!'
ORDER BY u.id LIMIT 21
SQL, ['viewer' => $viewer, 'after' => max(0, $after), 'query' => '%'.$query.'%']);
        $more = count($rows) > 20;
        $rows = array_slice($rows, 0, 20);
        return ['items' => array_map(fn ($row) => $this->person($row, $viewer), $rows),
            'nextCursor' => $more ? (int) end($rows)['id'] : null];
    }

    public function lists(int $viewer): array
    {
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
SELECT u.id, u.name, f.status, f.requester_id
FROM friendships f
JOIN "user" u ON u.id = CASE WHEN f.user_low_id = :viewer THEN f.user_high_id ELSE f.user_low_id END
WHERE f.user_low_id = :viewer OR f.user_high_id = :viewer
ORDER BY LOWER(u.name), u.id
SQL, ['viewer' => $viewer]);
        $result = ['friends' => [], 'incoming' => [], 'outgoing' => []];
        foreach ($rows as $row) {
            $person = $this->person($row, $viewer);
            $key = $person['relationship'] === 'friends' ? 'friends' : $person['relationship'];
            $result[$key][] = $person;
        }
        return $result;
    }

    public function request(int $viewer, int $other): void
    {
        $this->validatePair($viewer, $other);
        // Canonical pair + unique primary key also handles concurrent/crossed requests.
        $this->db->executeStatement(<<<'SQL'
INSERT INTO friendships (user_low_id, user_high_id, requester_id, status, created_at)
VALUES (:low, :high, :viewer, 'pending', CURRENT_TIMESTAMP)
ON CONFLICT (user_low_id, user_high_id) DO NOTHING
SQL, ['low' => min($viewer, $other), 'high' => max($viewer, $other), 'viewer' => $viewer]);
    }

    public function accept(int $viewer, int $other): void
    {
        $this->validatePair($viewer, $other);
        $updated = $this->db->executeStatement(<<<'SQL'
UPDATE friendships SET status = 'accepted'
WHERE user_low_id = :low AND user_high_id = :high AND requester_id = :other AND status = 'pending'
SQL, ['low' => min($viewer, $other), 'high' => max($viewer, $other), 'other' => $other]);
        if (!$updated) throw new ConflictHttpException('Não há solicitação recebida desse usuário para aceitar.');
    }

    public function remove(int $viewer, int $other): void
    {
        $this->validatePair($viewer, $other);
        $this->db->executeStatement('DELETE FROM friendships WHERE user_low_id = ? AND user_high_id = ?',
            [min($viewer, $other), max($viewer, $other)]);
    }

    private function validatePair(int $viewer, int $other): void
    {
        if ($viewer === $other) throw new BadRequestHttpException('Você não pode adicionar a si mesmo.');
        if (!$this->db->fetchOne('SELECT id FROM "user" WHERE id = ?', [$other])) {
            throw new NotFoundHttpException('Usuário não encontrado.');
        }
    }

    private function person(array $row, int $viewer): array
    {
        return ['id' => (int) $row['id'], 'name' => $row['name'], 'relationship' => match ($row['status']) {
            'accepted' => 'friends',
            'pending' => (int) $row['requester_id'] === $viewer ? 'outgoing' : 'incoming',
            default => 'none',
        }];
    }
}
