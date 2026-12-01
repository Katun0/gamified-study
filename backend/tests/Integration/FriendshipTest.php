<?php

namespace App\Tests\Integration;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FriendshipTest extends WebTestCase
{
    private $client;
    private EntityManagerInterface $em;
    private array $users = [];
    private array $tokens = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        foreach (['Alice', 'Bob', 'Carol'] as $name) {
            $user = (new User())->setName('FriendshipTest '.$name)->setEmail(uniqid('friend-', true).'@example.com')->setPassword('unused');
            $this->em->persist($user);
            $this->users[] = $user;
        }
        $this->em->flush();
        foreach ($this->users as $user) $this->tokens[] = self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    private function callAs(int $actor, string $method, string $path): array
    {
        $this->client->jsonRequest($method, $path, [], ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokens[$actor]]);
        return json_decode($this->client->getResponse()->getContent(), true) ?? [];
    }

    public function testRequestAcceptanceAndRemovalAreMutualAndPrivate(): void
    {
        [$alice, $bob, $carol] = array_map(fn ($user) => $user->getId(), $this->users);
        $this->callAs(0, 'POST', "/api/friends/$bob");
        self::assertResponseIsSuccessful();
        $this->callAs(0, 'POST', "/api/friends/$bob");
        $this->callAs(1, 'POST', "/api/friends/$alice"); // crossed request must not auto-accept
        self::assertCount(1, $this->callAs(0, 'GET', '/api/friends')['outgoing']);
        self::assertCount(1, $this->callAs(1, 'GET', '/api/friends')['incoming']);
        $this->callAs(0, 'POST', "/api/friends/$bob/accept");
        self::assertResponseStatusCodeSame(409);
        $this->callAs(2, 'POST', "/api/friends/$alice/accept");
        self::assertResponseStatusCodeSame(409);
        $this->callAs(2, 'DELETE', "/api/friends/$alice");
        self::assertCount(1, $this->callAs(1, 'GET', '/api/friends')['incoming']);
        $this->callAs(1, 'POST', "/api/friends/$alice/accept");
        self::assertResponseIsSuccessful();
        self::assertSame($bob, $this->callAs(0, 'GET', '/api/friends')['friends'][0]['id']);
        self::assertSame($alice, $this->callAs(1, 'GET', '/api/friends')['friends'][0]['id']);
        self::assertSame([], $this->callAs(2, 'GET', '/api/friends')['friends']);
        $people = $this->callAs(0, 'GET', '/api/people?q=FriendshipTest')['items'];
        self::assertNotContains($alice, array_column($people, 'id'));
        foreach ($people as $person) self::assertSame(['id', 'name', 'relationship'], array_keys($person));
        $this->callAs(1, 'DELETE', "/api/friends/$alice");
        self::assertSame([], $this->callAs(0, 'GET', '/api/friends')['friends']);
        self::assertSame([], $this->callAs(1, 'GET', '/api/friends')['friends']);
    }

    public function testRejectCancelAndInvalidTargets(): void
    {
        [$alice, $bob] = array_map(fn ($user) => $user->getId(), $this->users);
        $this->callAs(0, 'POST', "/api/friends/$alice");
        self::assertResponseStatusCodeSame(400);
        $this->callAs(0, 'POST', '/api/friends/2147483647');
        self::assertResponseStatusCodeSame(404);
        $this->callAs(0, 'POST', "/api/friends/$bob");
        $this->callAs(1, 'DELETE', "/api/friends/$alice");
        self::assertSame([], $this->callAs(0, 'GET', '/api/friends')['outgoing']);
        $this->callAs(0, 'POST', "/api/friends/$bob");
        $this->callAs(0, 'DELETE', "/api/friends/$bob");
        self::assertSame([], $this->callAs(1, 'GET', '/api/friends')['incoming']);
        self::assertSame([], $this->callAs(0, 'GET', '/api/people?q=%25')['items']);
    }

    public function testDiscoveryPaginationAndAnonymousAccess(): void
    {
        $prefix = uniqid('Paging');
        for ($i = 0; $i < 23; $i++) {
            $this->em->persist((new User())->setName($prefix.' '.$i)->setEmail($prefix.$i.'@example.com')->setPassword('unused'));
        }
        $this->em->flush();
        $first = $this->callAs(0, 'GET', '/api/people?q='.$prefix);
        self::assertCount(20, $first['items']);
        $second = $this->callAs(0, 'GET', '/api/people?q='.$prefix.'&after='.$first['nextCursor']);
        self::assertCount(3, $second['items']);
        self::assertNull($second['nextCursor']);
        self::assertSame([], array_intersect(array_column($first['items'], 'id'), array_column($second['items'], 'id')));
        foreach ([['GET', '/api/people'], ['GET', '/api/friends'], ['POST', '/api/friends/1'], ['POST', '/api/friends/1/accept'], ['DELETE', '/api/friends/1']] as [$method, $path]) {
            $this->client->request($method, $path, server: ['HTTP_AUTHORIZATION' => '']);
            self::assertResponseStatusCodeSame(401);
        }
    }
}
