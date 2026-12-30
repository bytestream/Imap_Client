<?php
/**
 * Tests that opening a mailbox applies the changes on the server to the
 * cache of that mailbox.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketMailboxSyncTest extends \PHPUnit\Framework\TestCase
{
    const CONDSTORE = 'IMAP4rev1 ENABLE CONDSTORE UNSELECT';
    const QRESYNC = 'IMAP4rev1 ENABLE CONDSTORE QRESYNC UNSELECT';

    /** @var Horde_Imap_Client_Cache_Backend_Cache */
    private $cache;

    /** @var Horde_Imap_Client_Stub_Connection */
    private $connection;

    public function setUp(): void
    {
        parent::setUp();
        $this->cache = new Horde_Imap_Client_Cache_Backend_Cache(array(
            'cacheob' => new Horde_Imap_Client_Stub_Cache(),
            'hostspec' => 'localhost',
            'port' => 143,
            'username' => 'user',
        ));
        foreach (array('INBOX', 'Sent') as $mailbox) {
            $this->cache->setMetaData($mailbox, array(
                'uidvalid' => 1,
                Horde_Imap_Client_Base::CACHE_MODSEQ => 10,
            ));
            $this->cache->set($mailbox, array_fill_keys(array(1, 2, 3), array('HICflags' => array())), 1);
        }
    }

    public function tearDown(): void
    {
        $this->connection->close();
        parent::tearDown();
    }

    public function testDeletedMessagesAreFoundWithoutQresync()
    {
        $socket = $this->createSocket(self::CONDSTORE, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '5 OK Fetch completed.',
            '* SEARCH 1 3',
            '6 OK Search completed.',
        ));

        $socket->openMailbox('INBOX');

        $this->assertSame(array(1, 3), array_keys($this->cachedFlags('INBOX')));
        $this->assertSame(
            array('syncmodseq' => 10, 'syncvanished' => array(2)),
            $this->syncStatus($socket, Horde_Imap_Client::STATUS_SYNCVANISHED)
        );
    }

    /**
     * iCloud and Purelymail don't announce with CLOSED that they switch to
     * the new mailbox.
     */
    public function testSwitchesMailboxWithoutClosedResponse()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* 7 EXISTS',
            '* OK [UIDVALIDITY 1] UIDs valid',
            '* OK [PERMANENTFLAGS (\Seen)] Limited',
            '* OK [HIGHESTMODSEQ 10] Highest',
            '5 OK [READ-WRITE] Select completed.',
        ));

        $socket->openMailbox('INBOX');
        $status = $socket->status('Sent', Horde_Imap_Client::STATUS_PERMFLAGS | Horde_Imap_Client::STATUS_MESSAGES);

        $this->assertSame(array('messages' => 7, 'permflags' => array('\seen')), $status);
        $this->assertSame('Sent', strval($socket->currentMailbox()['mailbox']));
        $this->assertSame(
            array('3 ENABLE QRESYNC', '4 EXAMINE INBOX', '5 SELECT Sent'),
            array_slice($this->connection->written, 2)
        );
    }

    /**
     * Until the CLOSED response, the server reports the state of the previous
     * mailbox (RFC 7162 [3.2.11]).
     */
    public function testIgnoresStateOfPreviousMailbox()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* VANISHED 2',
            '* 2 EXISTS',
            '* 2 RECENT',
            '* 1 FETCH (UID 1 MODSEQ (99) FLAGS (\Flagged))',
            '* OK [HIGHESTMODSEQ 99] Highest',
            '* OK [CLOSED] Previous mailbox closed.',
            '* 0 RECENT',
            ...$this->selectResponses(5, 10),
        ));

        $socket->openMailbox('INBOX');
        $socket->openMailbox('Sent');

        foreach (array('INBOX', 'Sent') as $mailbox) {
            $this->assertSame(array(1 => array(), 2 => array(), 3 => array()), $this->cachedFlags($mailbox));
            $this->assertSame(10, $this->cachedModSeq($mailbox));
        }
        $this->assertEquals(
            array('highestmodseq' => 10, 'messages' => 3, 'recent_total' => 0),
            $socket->status(
                'Sent',
                Horde_Imap_Client::STATUS_HIGHESTMODSEQ |
                Horde_Imap_Client::STATUS_MESSAGES |
                Horde_Imap_Client::STATUS_RECENT_TOTAL
            )
        );
    }

    public function testIgnoresModSeqOfPreviousMailbox()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* OK [HIGHESTMODSEQ 99] Highest',
            '* OK [CLOSED] Previous mailbox closed.',
            '* 3 EXISTS',
            '* OK [UIDVALIDITY 1] UIDs valid',
            '5 OK [READ-ONLY] Examine completed.',
        ));

        $socket->openMailbox('INBOX');
        $socket->openMailbox('Sent');

        $this->assertSame(
            array('4 EXAMINE INBOX', '5 EXAMINE Sent'),
            array_slice($this->connection->written, 3)
        );
        $this->assertSame(10, $this->cachedModSeq('Sent'));
    }

    public function testSyncsCacheAfterSelect()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '* VANISHED (EARLIER) 2',
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '5 OK Fetch completed.',
        ));

        $socket->openMailbox('INBOX');

        $this->assertSame(
            array('4 EXAMINE INBOX', '5 UID FETCH 1:3 (FLAGS) (CHANGEDSINCE 10 VANISHED)'),
            array_slice($this->connection->written, 3)
        );
        $this->assertSame(array(1 => array('\seen'), 3 => array()), $this->cachedFlags('INBOX'));
        $this->assertSame(20, $this->cachedModSeq('INBOX'));
        $this->assertSame(
            array('syncmodseq' => 10, 'syncflaguids' => array(1), 'syncvanished' => array(2), 'highestmodseq' => 20),
            $this->syncStatus(
                $socket,
                Horde_Imap_Client::STATUS_SYNCFLAGUIDS |
                Horde_Imap_Client::STATUS_SYNCVANISHED |
                Horde_Imap_Client::STATUS_HIGHESTMODSEQ
            )
        );
    }

    public function testAppliesChangesDespiteChangeWithoutUid()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '* 3 FETCH (FLAGS (\Answered))',
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '5 OK Fetch completed.',
        ));

        $socket->openMailbox('INBOX');

        $this->assertSame(array(1 => array('\seen'), 2 => array(), 3 => array()), $this->cachedFlags('INBOX'));
    }

    public function testRequestsChangesOfManyMessagesAsRange()
    {
        $this->cache->set('INBOX', array_fill_keys(range(1, 5001, 2), array('HICflags' => array())), 1);
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '5 OK Fetch completed.',
        ));

        $socket->openMailbox('INBOX');

        $this->assertSame(
            array('5 UID FETCH 1:5001 (FLAGS) (CHANGEDSINCE 10 VANISHED)'),
            array_slice($this->connection->written, 4)
        );
    }

    public function testSplitsRequestForManyMessagesWithoutQresync()
    {
        $this->cache->set('INBOX', array_fill_keys(range(1, 5001, 2), array('HICflags' => array())), 1);
        $socket = $this->createSocket(self::CONDSTORE, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '5 OK Fetch completed.',
            '6 OK Fetch completed.',
            '7 NO Search failed.',
        ));

        $socket->openMailbox('INBOX');

        $this->assertStringStartsWith('5 UID FETCH 1:3,5,7,', $this->connection->written[4]);
        $this->assertStringEndsWith(',5001 (FLAGS) (CHANGEDSINCE 10)', $this->connection->written[5]);
    }

    /**
     * @dataProvider failedSyncProvider
     */
    public function testRepeatsFailedSync($capability, array $responses, $tag)
    {
        $socket = $this->createSocket($capability, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            ...$responses,
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            $tag . ' OK Fetch completed.',
            ...$this->selectResponses($tag + 1, 20),
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            ($tag + 2) . ' OK Fetch completed.',
            '* SEARCH 1 2 3',
            ($tag + 3) . ' OK Search completed.',
        ));
        $query = new Horde_Imap_Client_Fetch_Query();
        $query->flags();

        $socket->openMailbox('INBOX');

        $this->assertSame(10, $this->cachedModSeq('INBOX'));
        $this->assertSame(array('syncmodseq' => 0), $this->syncStatus($socket, 0));
        $flags = $socket->fetch('INBOX', $query, array('ids' => new Horde_Imap_Client_Ids(1)));
        $this->assertSame(array('\seen'), $flags[1]->getFlags());

        $socket->openMailbox('INBOX', Horde_Imap_Client::OPEN_READWRITE);

        $this->assertSame(20, $this->cachedModSeq('INBOX'));
    }

    public function failedSyncProvider()
    {
        return array(
            'refused with QRESYNC' => array(self::QRESYNC, array('5 BAD Unknown modifier.'), 6),
            'change without UID' => array(
                self::QRESYNC,
                array(
                    '* VANISHED (EARLIER) 2',
                    '* 3 FETCH (MODSEQ (21) FLAGS (\Answered))',
                    '5 OK Fetch completed.',
                    '6 OK Unselect completed.',
                    ...$this->selectResponses(7, 20),
                ),
                8,
            ),
            'change without UID in flags' => array(
                self::CONDSTORE,
                array(
                    '* 3 FETCH (MODSEQ (21) FLAGS (\Answered))',
                    '5 OK Fetch completed.',
                    '6 OK Unselect completed.',
                    ...$this->selectResponses(7, 20),
                ),
                8,
            ),
            'change without UID in search' => array(
                self::CONDSTORE,
                array(
                    '5 OK Fetch completed.',
                    '* 3 FETCH (MODSEQ (21) FLAGS (\Answered))',
                    '* SEARCH 1 3',
                    '6 OK Search completed.',
                    '7 OK Unselect completed.',
                    ...$this->selectResponses(8, 20),
                ),
                9,
            ),
            'refused flags' => array(self::CONDSTORE, array('5 NO Try again later.'), 6),
            'refused search' => array(self::CONDSTORE, array('5 OK Fetch completed.', '6 NO Try again later.'), 7),
        );
    }

    public function testNewMessagesAreCountedAfterChangeWithoutUid()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '* 3 FETCH (MODSEQ (21) FLAGS (\Answered))',
            '5 OK Fetch completed.',
            '6 OK Unselect completed.',
            '* OK [UIDNEXT 4] Predicted next UID',
            ...$this->selectResponses(7, 21),
            '* 4 EXISTS',
            '8 OK Noop completed.',
        ));

        $socket->openMailbox('INBOX');
        $socket->noop();

        $this->assertSame(
            array('messages' => 4, 'uidnext' => 5),
            $socket->status('INBOX', Horde_Imap_Client::STATUS_MESSAGES | Horde_Imap_Client::STATUS_UIDNEXT)
        );
    }

    public function testLostConnectionKeepsModSeq()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '* BYE Shutting down.',
        ));

        try {
            $socket->openMailbox('INBOX');
            $this->fail('The lost connection was not reported.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame(Horde_Imap_Client_Exception::DISCONNECT, $e->getCode());
        }

        $this->assertSame(10, $this->cachedModSeq('INBOX'));
    }

    /**
     * An empty cache can't be outdated, but which messages changed since the
     * last access is unknown.
     */
    public function testEmptyCacheIsInSync()
    {
        $this->cache->deleteMsgs('INBOX', array(1, 2, 3));
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 20),
        ));

        $socket->openMailbox('INBOX');

        $this->assertSame(20, $this->cachedModSeq('INBOX'));
        $this->assertSame(array('syncmodseq' => 0), $this->syncStatus($socket, 0));
    }

    /**
     * The server can report a change while it still delays the response for an
     * older deletion (RFC 7162 [6]).
     */
    public function testStoresModSeqBeforeDelayedDeletion()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '5 OK [HIGHESTMODSEQ 12] Still delaying VANISHED.',
        ));

        $socket->openMailbox('INBOX');
        $socket->noop();

        $this->assertSame(12, $this->cachedModSeq('INBOX'));
        $this->assertSame(
            array('highestmodseq' => 12),
            $socket->status('INBOX', Horde_Imap_Client::STATUS_HIGHESTMODSEQ)
        );
    }

    public function testDoesNotUseCachedSearchDuringDelayedDeletion()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            '* OK [UIDNEXT 4] Predicted next UID',
            ...$this->selectResponses(4, 10),
            '* SEARCH 1 2 3',
            '5 OK Search completed.',
            '* SEARCH',
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '6 OK [HIGHESTMODSEQ 10] Search completed.',
            '* SEARCH 2 3',
            '7 OK Search completed.',
        ));
        $unseen = new Horde_Imap_Client_Search_Query();
        $unseen->flag(Horde_Imap_Client::FLAG_SEEN, false);
        $flagged = new Horde_Imap_Client_Search_Query();
        $flagged->flag(Horde_Imap_Client::FLAG_FLAGGED);

        $socket->search('INBOX', $unseen);
        $socket->search('INBOX', $flagged);

        $this->assertSame(array(2, 3), $socket->search('INBOX', $unseen)['match']->ids);
    }

    /**
     * Without flags, the MODSEQ belongs to a change that is still unknown.
     */
    public function testStoresModSeqOnlyWithFlagsWithoutQresync()
    {
        $socket = $this->createSocket(self::CONDSTORE, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* OK [HIGHESTMODSEQ 15] Highest',
            '5 OK Noop completed.',
            '* 1 FETCH (UID 1 MODSEQ (15) FLAGS (\Seen))',
            '6 OK Noop completed.',
        ));

        $socket->openMailbox('INBOX');
        $socket->noop();
        $this->assertSame(10, $this->cachedModSeq('INBOX'));

        $socket->noop();
        $this->assertSame(15, $this->cachedModSeq('INBOX'));
    }

    /**
     * A STATUS response is no proof that all changes were reported.
     */
    public function testDoesNotStoreModSeqOfStatusResponse()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '* STATUS INBOX (HIGHESTMODSEQ 30)',
            '* 1 FETCH (UID 1 MODSEQ (9) FLAGS (\Seen))',
            '5 OK Noop completed.',
        ));

        $socket->openMailbox('INBOX');
        $socket->noop();

        $this->assertSame(10, $this->cachedModSeq('INBOX'));
    }

    /**
     * After BAD, the server can still have the previous mailbox selected.
     */
    public function testSelectsAgainAfterBadResponse()
    {
        $socket = $this->createSocket(self::QRESYNC, array(
            '3 OK Enabled.',
            ...$this->selectResponses(4, 10),
            '5 BAD Internal error.',
            '* VANISHED 2',
            '* 1 EXPUNGE',
            '6 OK Noop completed.',
            ...$this->selectResponses(7, 10),
        ));
        $socket->openMailbox('INBOX');

        try {
            $socket->openMailbox('Sent');
            $this->fail('The BAD response was not reported.');
        } catch (Horde_Imap_Client_Exception_ServerResponse $e) {
            $this->assertNull($socket->currentMailbox());
        }
        $socket->noop();
        $socket->openMailbox('Sent');

        $this->assertSame(
            array('5 EXAMINE Sent', '6 NOOP', '7 EXAMINE Sent'),
            array_slice($this->connection->written, 4)
        );
    }

    private function cachedModSeq($mailbox)
    {
        return intval($this->cache->getMetaData($mailbox, 1, array())[Horde_Imap_Client_Base::CACHE_MODSEQ]);
    }

    private function cachedFlags($mailbox)
    {
        return array_map(
            function ($message) {
                return $message['HICflags'];
            },
            $this->cache->get($mailbox, $this->cache->getCachedUids($mailbox, 1), array(), 1)
        );
    }

    private function createSocket($capability, array $responses)
    {
        $this->connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY ' . $capability,
            '1 OK Capability completed.',
            '2 OK [CAPABILITY ' . $capability . '] Logged in.',
            ...$responses,
        ), true);
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'cache' => array('backend' => $this->cache),
            'password' => 'pass',
            'username' => 'user',
        ));
        $socket->setConnection($this->connection);

        return $socket;
    }

    private function selectResponses($tag, $modseq)
    {
        return array(
            '* 3 EXISTS',
            '* OK [UIDVALIDITY 1] UIDs valid',
            '* OK [HIGHESTMODSEQ ' . $modseq . '] Highest',
            $tag . ' OK [READ-ONLY] Examine completed.',
        );
    }

    private function syncStatus(Horde_Imap_Client_Stub_Socket $socket, $flags)
    {
        return array_map(
            function ($value) {
                return ($value instanceof Horde_Imap_Client_Ids) ? $value->ids : $value;
            },
            $socket->status('INBOX', Horde_Imap_Client::STATUS_SYNCMODSEQ | $flags)
        );
    }
}
