<?php

namespace App\Controller;

use App\Entity\User;
use App\Social\Friendships;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class FriendshipController
{
    #[Route('/api/people', methods: ['GET'])]
    public function people(Request $request, Friendships $friendships, #[CurrentUser] User $user): JsonResponse
    {
        $query = $request->query->getString('q');
        if (mb_strlen($query) > 100) return new JsonResponse(['error' => 'Busque por até 100 caracteres.'], 422);
        return new JsonResponse($friendships->people($user->getId(), $query, $request->query->getInt('after')), headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/friends', methods: ['GET'])]
    public function lists(Friendships $friendships, #[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($friendships->lists($user->getId()), headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/api/friends/{id<\d+>}', methods: ['POST'])]
    public function request(int $id, Friendships $friendships, #[CurrentUser] User $user): JsonResponse
    {
        $friendships->request($user->getId(), $id);
        return new JsonResponse(['ok' => true]);
    }

    #[Route('/api/friends/{id<\d+>}/accept', methods: ['POST'])]
    public function accept(int $id, Friendships $friendships, #[CurrentUser] User $user): JsonResponse
    {
        $friendships->accept($user->getId(), $id);
        return new JsonResponse(['ok' => true]);
    }

    #[Route('/api/friends/{id<\d+>}', methods: ['DELETE'])]
    public function remove(int $id, Friendships $friendships, #[CurrentUser] User $user): JsonResponse
    {
        $friendships->remove($user->getId(), $id);
        return new JsonResponse(['ok' => true]);
    }
}
