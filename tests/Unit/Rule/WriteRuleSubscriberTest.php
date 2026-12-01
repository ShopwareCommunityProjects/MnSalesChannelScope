<?php declare(strict_types=1);

namespace Mn\SalesChannelScope\Tests\Unit\Rule;

use Mn\SalesChannelScope\Exception\ChannelScopeException;
use Mn\SalesChannelScope\Rule\WriteRule;
use Mn\SalesChannelScope\Rule\WriteScope;
use Mn\SalesChannelScope\Subscriber\DeleteGuardSubscriber;
use Mn\SalesChannelScope\Subscriber\WriteRuleSubscriber;
use Mn\SalesChannelScope\Tests\Ids;
use Mn\SalesChannelScope\Write\CheckedDeletes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Content\Newsletter\Aggregate\NewsletterRecipient\NewsletterRecipientDefinition;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntityDeleteEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\DeleteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\InsertCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\UpdateCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\WriteCommand;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityExistence;
use Shopware\Core\Framework\DataAbstractionLayer\Write\EntityWriteGatewayInterface;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Validation\PreWriteValidationEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Write\WriteContext;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticDefinitionInstanceRegistry;
use Symfony\Component\Validator\Validation;

#[CoversClass(WriteRuleSubscriber::class)]
#[CoversClass(WriteScope::class)]
#[CoversClass(DeleteGuardSubscriber::class)]
#[CoversClass(CheckedDeletes::class)]
class WriteRuleSubscriberTest extends TestCase
{
    public function testTheFirstReasonRefusesTheCommand(): void
    {
        $event = $this->event([$this->insert(), $this->insert()]);
        $calls = 0;
        $rules = [
            $this->rule(static function () use (&$calls): string {
                ++$calls;

                return 'no';
            }),
            $this->rule(static fn () => static::fail('later rules are skipped once a command is refused')),
        ];

        (new WriteRuleSubscriber(Ids::scope(), $rules))->onPreWrite($event);

        static::assertSame(2, $calls);
        static::assertCount(2, $event->getExceptions()->getExceptions());
        static::assertInstanceOf(ChannelScopeException::class, $event->getExceptions()->getExceptions()[0]);
    }

    public function testRulesSeeTheWholeWrite(): void
    {
        $first = $this->insert();
        $seen = null;
        $rule = $this->rule(static function (WriteCommand $command, WriteScope $scope) use (&$seen): ?string {
            $seen = $scope;

            return null;
        });

        $event = $this->event([$first]);
        (new WriteRuleSubscriber(Ids::scope(), [$rule]))->onPreWrite($event);

        static::assertInstanceOf(WriteScope::class, $seen);
        static::assertSame([Ids::DE], $seen->salesChannelIds());
        static::assertSame($first, $seen->insertOf('newsletter_recipient', Uuid::fromBytesToHex($first->getPrimaryKey()['id'])));
        static::assertTrue($seen->isOwn(Uuid::fromHexToBytes(Ids::DE)));
        static::assertTrue($seen->ownsAll([Ids::DE]));
        static::assertFalse($seen->ownsAll([Ids::DE, Ids::EN]));
        static::assertFalse($seen->ownsAll([]));
        static::assertSame([], $event->getExceptions()->getExceptions());
    }

    public function testDeletesAreCheckedAgainWithTheWholeWrite(): void
    {
        // an extension rule that refuses deleting an acme record when the same write also changes something
        $calls = [];
        $rule = $this->rule(static function (WriteCommand $command, WriteScope $scope) use (&$calls): ?string {
            if (!$command instanceof DeleteCommand || $command->getEntityName() !== 'acme_record') {
                return null;
            }
            $others = array_filter($scope->commands(), static fn (WriteCommand $other) => !$other instanceof DeleteCommand);
            $calls[] = \count($scope->commands());

            return $others === [] ? null : 'not together with other changes';
        });
        $checked = new CheckedDeletes();
        $rules = new WriteRuleSubscriber(Ids::scope(), [$rule]);
        $marked = $this->mocked(DeleteCommand::class, 'acme_record');
        $unmarked = $this->mocked(DeleteCommand::class, 'acme_record');
        $update = $this->mocked(UpdateCommand::class, 'acme_record');
        $write = WriteContext::createFromContext(Ids::context());

        // early check (before Shopware's delete listeners): only the delete commands, allowed, marked
        (new DeleteGuardSubscriber(Ids::scope(), $checked, [$rules]))->onDelete(EntityDeleteEvent::create($write, [$marked]));
        static::assertTrue($checked->isAllowed($marked));
        static::assertFalse($checked->isAllowed($unmarked));

        // validation of the whole write: the rule sees every command, also the marked delete
        $event = new PreWriteValidationEvent($write, [$marked, $unmarked, $update]);
        $rules->onPreWrite($event);

        static::assertSame([1, 3, 3], $calls, 'called early with the deletes only, then for both deletes with the whole write');
        static::assertCount(2, $event->getExceptions()->getExceptions(), 'both deletes refused, the marked one too; the update allowed');
    }

    public function testUnrestrictedUsersAreNotChecked(): void
    {
        $event = $this->event([$this->insert()], Ids::context(Ids::FREE_USER));
        (new WriteRuleSubscriber(Ids::scope(), [$this->rule(static fn () => 'no')]))->onPreWrite($event);

        static::assertSame([], $event->getExceptions()->getExceptions());
    }

    /**
     * @param class-string<WriteCommand> $class
     */
    private function mocked(string $class, string $entity): WriteCommand
    {
        $command = $this->createMock($class);
        $command->method('getEntityName')->willReturn($entity);
        $command->method('getPrimaryKey')->willReturn(['id' => Uuid::randomBytes()]);
        $command->method('getPayload')->willReturn([]);

        return $command;
    }

    private function rule(\Closure $deny): WriteRule
    {
        return new class($deny) implements WriteRule {
            public function __construct(private readonly \Closure $deny)
            {
            }

            public function deny(WriteCommand $command, WriteScope $scope): ?string
            {
                return ($this->deny)($command, $scope);
            }
        };
    }

    /**
     * @param list<WriteCommand> $commands
     */
    private function event(array $commands, ?Context $context = null): PreWriteValidationEvent
    {
        return new PreWriteValidationEvent(WriteContext::createFromContext($context ?? Ids::context()), $commands);
    }

    private function insert(): InsertCommand
    {
        $registry = new StaticDefinitionInstanceRegistry([NewsletterRecipientDefinition::class], Validation::createValidator(), $this->createMock(EntityWriteGatewayInterface::class));

        return new InsertCommand($registry->get(NewsletterRecipientDefinition::class), [], ['id' => Uuid::randomBytes()], new EntityExistence('newsletter_recipient', [], false, false, false, []), '');
    }
}
