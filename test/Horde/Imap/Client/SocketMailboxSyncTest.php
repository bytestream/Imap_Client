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
