<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'friendships')]
#[ORM\Index(name: 'idx_friendship_high', columns: ['user_high_id'])]
#[ORM\Index(name: 'idx_friendship_requester', columns: ['requester_id'])]
class Friendship
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_low_id', nullable: false, onDelete: 'CASCADE')]
    private User $userLow;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_high_id', nullable: false, onDelete: 'CASCADE')]
    private User $userHigh;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $requester;

    #[ORM\Column(length: 10)]
    private string $status = 'pending';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
}
