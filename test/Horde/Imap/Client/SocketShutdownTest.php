<?php
/**
 * Tests that clients are freed once they are no longer used, and that the
 * clients still in use log out at the end of the process.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketShutdownTest extends \PHPUnit\Framework\TestCase
{
    /** @var Horde_Imap_Client_Socket_Connection_Base[] */
    private $connections = array();

    /**
     * Disconnects the clients of a test, so that they don't log out at the
     * end of the test run, even if a failed test keeps them.
     */
    public function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }
        parent::tearDown();
    }

    public function testDroppedClientIsFreedWithoutLoggingOut()
    {
        $connection = $this->createLoginConnection();
        $socket = $this->createSocket($connection);
        $socket->login();
        $ref = WeakReference::create($socket);

        unset($socket);
        gc_collect_cycles();

        $this->assertNull($ref->get());
        $this->assertSame(array('1 CAPABILITY', '2 LOGIN user pass'), $connection->written);
    }

    /**
     * The queued ENABLE has to reach the server, at the latest with the
     * logout.
     */
    public function testDroppedClientBehindImapproxyIsKeptUntilItLogsOut()
    {
        $connection = $this->createLoginConnection(array(
            '* ENABLED QRESYNC',
            '3 OK Enabled.',
            '* BYE Logging out',
            '4 OK Logout completed.',
        ));
        $socket = $this->createSocket($connection);
        $socket->setInit('imapproxy', true);
        $socket->login();
        $ref = WeakReference::create($socket);

        unset($socket);

        $this->assertKeptUntilLogout($ref);
        $this->assertSame(
            array('1 CAPABILITY', '2 LOGIN user pass', '3 ENABLE QRESYNC', '4 LOGOUT'),
            $connection->written
        );
    }

    public function testClientBehindImapproxyIsFreedAfterSendingEnable()
    {
        $connection = $this->createLoginConnection(array(
            '* ENABLED QRESYNC',
            '3 OK Enabled.',
            '* STATUS INBOX (MESSAGES 1)',
            '4 OK Status completed.',
        ));
        $socket = $this->createSocket($connection);
        $socket->setInit('imapproxy', true);
        $socket->status('INBOX', Horde_Imap_Client::STATUS_MESSAGES);
        $ref = WeakReference::create($socket);

        unset($socket);
        gc_collect_cycles();

        $this->assertNull($ref->get());
        $this->assertSame(
            array('1 CAPABILITY', '2 LOGIN user pass', '3 ENABLE QRESYNC', '4 STATUS INBOX (MESSAGES)'),
            $connection->written
        );
    }

    public function testDroppedPop3ClientWithDeletionsIsKeptUntilItLogsOut()
    {
        $connection = new Horde_Imap_Client_Stub_Pop3Connection(array('+OK', '+OK'));
        $pop3 = $this->createPop3WithDeletion($connection);
        $ref = WeakReference::create($pop3);

        unset($pop3);

        $this->assertKeptUntilLogout($ref);
        $this->assertSame(array('DELE 1', 'QUIT'), $connection->written);
    }

    public function testDroppedPop3ClientWithDeletionsLogsOutAtEndOfProcess()
    {
        $this->assertShutdownOutput('pop3-deleted', "DELE 1\nQUIT\n");
    }

    public function testPop3ClientIsFreedAfterFailedLogout()
    {
        $connection = new Horde_Imap_Client_Stub_Pop3Connection(array('+OK'));
        $pop3 = $this->createPop3WithDeletion($connection);
        $ref = WeakReference::create($pop3);
        $connection->fail = true;

        try {
            $pop3->logout();
        } catch (RuntimeException $e) {
            unset($e);
        }
        unset($pop3);
        gc_collect_cycles();

        $this->assertNull($ref->get());
    }

    public function testPop3ClientIsFreedAfterUndoingDeletions()
    {
        $connection = new Horde_Imap_Client_Stub_Pop3Connection(array('+OK', '+OK'));
        $pop3 = $this->createPop3WithDeletion($connection);
        $ref = WeakReference::create($pop3);

        $pop3->store('INBOX', array('replace' => array()));
        unset($pop3);
        gc_collect_cycles();

        $this->assertNull($ref->get());
        $this->assertSame(array('DELE 1', 'RSET'), $connection->written);
    }

    public function testDroppedClientDoesNotLogOutAtEndOfProcess()
    {
        $this->assertShutdownOutput('dropped', '');
    }

    public function testClientInUseLogsOutAtEndOfProcess()
    {
        $this->assertShutdownOutput('end', "1 LOGOUT\n");
    }

    public function testClientInUseLogsOutAfterFatalError()
    {
        $errors = $this->assertShutdownOutput('fatal', "1 LOGOUT\n", 255);

        $this->assertStringContainsString('Cannot redeclare', $errors);
    }

    public function testClientCreatedAfterFailedLogoutLogsOut()
    {
        $errors = $this->assertShutdownOutput('exception-client', "shutdown function\n1 LOGOUT\n", 255);

        $this->assertStringContainsString('Uncaught RuntimeException: Write failed.', $errors);
    }

    public function testFailedLogoutStopsNeitherClientsNorShutdownFunctions()
    {
        $errors = $this->assertShutdownOutput('exception', "1 LOGOUT\nshutdown function\n", 255);

        $this->assertStringContainsString('Uncaught RuntimeException: Write failed.', $errors);
    }

    /**
     * Before PHP 8.3, an exception in a shutdown function ends the process,
     * even with an exception handler.
     *
     * @requires PHP >= 8.3
     */
    public function testEachFailedLogoutReachesExceptionHandler()
    {
        list(, $errors) = $this->runShutdownScript('exception-handler');

        $this->assertSame("Write failed.\nWrite failed.\n", $errors);
    }

    public function testClientsLogOutBeforeLaterShutdownFunctions()
    {
        $this->assertShutdownOutput('shutdown-function', "1 LOGOUT\nshutdown function\n1 LOGOUT\n");
    }

    public function testExitInLaterShutdownFunctionDoesNotSkipLogout()
    {
        $this->assertShutdownOutput('exit', "1 LOGOUT\nexit\n");
    }

    public function testClientUsedByLaterShutdownFunctionLogsOutAgain()
    {
        $this->assertShutdownOutput('reuse', "1 LOGOUT\nshutdown function\n2 LOGOUT\n");
    }

    private function createLoginConnection(array $responses = array())
    {
        return new Horde_Imap_Client_Stub_Connection(array_merge(
            array(
                '* CAPABILITY IMAP4rev1 ENABLE QRESYNC',
                '1 OK Capability completed.',
                '2 OK [CAPABILITY IMAP4rev1 ENABLE QRESYNC] Logged in.',
            ),
            $responses
        ), true);
    }

    private function createSocket(Horde_Imap_Client_Stub_Connection $connection)
    {
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'cache' => array('backend' => new Horde_Imap_Client_Cache_Backend_Null()),
            'password' => 'pass',
            'username' => 'user',
        ));
        $socket->setConnection($connection);
        $this->connections[] = $connection;

        return $socket;
    }

    private function createPop3WithDeletion(Horde_Imap_Client_Stub_Pop3Connection $connection)
    {
        $this->connections[] = $connection;

        return Horde_Imap_Client_Stub_Pop3::createWithDeletion($connection);
    }

    /**
     * Checks that the dropped client is kept, and freed once it logs out.
     */
    private function assertKeptUntilLogout(WeakReference $ref)
    {
        gc_collect_cycles();
        $this->assertNotNull($ref->get());

        $ref->get()->logout();
        gc_collect_cycles();

        $this->assertNull($ref->get());
    }

    /**
     * @return string  The script's error output.
     */
    private function assertShutdownOutput($mode, $output, $status = 0)
    {
        list($actual, $errors, $actualStatus) = $this->runShutdownScript($mode);

        $this->assertSame($output, $actual, $errors);
        $this->assertSame($status, $actualStatus);

        return $errors;
    }

    /**
     * @return array  The script's standard output, error output and exit
     *                status.
     */
    private function runShutdownScript($mode)
    {
        if (PHP_SAPI !== 'cli') {
            $this->markTestSkipped('Runs a script with the PHP CLI.');
        }

        /* A file, so that the script can't block on a full pipe. */
        $errors = tmpfile();
        $process = proc_open(
            array(PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/fixtures/shutdown_logout.php', $mode),
            array(1 => array('pipe', 'w'), 2 => $errors),
            $pipes
        );
        $this->assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $status = proc_close($process);
        rewind($errors);

        return array($output, stream_get_contents($errors), $status);
    }
}
