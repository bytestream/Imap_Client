<?php
/**
 * Tests that clients are freed once they are no longer used, and that each
 * client logs out when it is freed or at the end of the process.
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
     * Disconnects the clients of a test, so that they don't log out when
     * they are freed later, even if a failed test keeps them.
     */
    public function tearDown(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }
        parent::tearDown();
    }

    public function testDroppedClientLogsOutWhenFreed()
    {
        $connection = $this->createLoginConnection();
        $socket = $this->createSocket($connection);
        $socket->login();
        $ref = WeakReference::create($socket);

        unset($socket);
        /* A client is part of a reference cycle. Before PHP 8.1, the cycle
         * collector frees an object with a destructor only in the run after
         * the one that called the destructor. */
        gc_collect_cycles();
        gc_collect_cycles();

        $this->assertNull($ref->get());
        $this->assertSame(
            array('1 CAPABILITY', '2 LOGIN user pass', '3 LOGOUT'),
            $connection->written
        );
    }

    public function testExceptionFromLogoutOfDroppedClientDoesNotEscape()
    {
        $connection = new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK Capability completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.',
        ), true);
        $socket = $this->createSocket($connection);
        $socket->login();

        unset($socket);
        gc_collect_cycles();
        gc_collect_cycles();

        $this->assertSame(
            array('1 CAPABILITY', '2 LOGIN user pass', '3 LOGOUT'),
            $connection->written
        );
    }

    public function testFailedCloneDoesNotLogOutTheClient()
    {
        $connection = $this->createLoginConnection();
        $socket = $this->createSocket($connection);
        $socket->login();

        try {
            clone $socket;
            $this->fail('The client was cloned.');
        } catch (LogicException $e) {
        }

        $this->assertSame(array('1 CAPABILITY', '2 LOGIN user pass'), $connection->written);
    }

    public function testClientInUseLogsOutAfterFatalError()
    {
        $result = $this->runShutdownScript('fatal');

        $this->assertSame("1 LOGOUT\n", $result['output'], $result['errors']);
        $this->assertSame(255, $result['status']);
        $this->assertStringContainsString('Cannot redeclare', $result['errors']);
    }

    /**
     * The client logs out at the end of the process, before the later
     * shutdown function, and again once it is freed after logging in again
     * in that function.
     */
    public function testClientUsedByLaterShutdownFunctionLogsOutAgain()
    {
        $result = $this->runShutdownScript('reuse');

        $this->assertSame("1 LOGOUT\nshutdown function\n2 LOGOUT\n", $result['output']);
        $this->assertSame('', $result['errors']);
        $this->assertSame(0, $result['status']);
    }

    private function createLoginConnection()
    {
        return new Horde_Imap_Client_Stub_Connection(array(
            '* CAPABILITY IMAP4rev1',
            '1 OK Capability completed.',
            '2 OK [CAPABILITY IMAP4rev1] Logged in.',
            '* BYE Logging out',
            '3 OK Logout completed.',
        ), true);
    }

    private function createSocket(Horde_Imap_Client_Stub_Connection $connection)
    {
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'password' => 'pass',
            'username' => 'user',
        ));
        $socket->setConnection($connection);
        $this->connections[] = $connection;

        return $socket;
    }

    /**
     * @return array  The script's standard output ('output'), error output
     *                ('errors') and exit status ('status').
     */
    private function runShutdownScript($mode)
    {
        if (PHP_SAPI !== 'cli') {
            $this->markTestSkipped('Runs a script with the PHP CLI.');
        }

        /* Files, so that the script can't block on a full pipe. */
        $output = tmpfile();
        $errors = tmpfile();
        $process = proc_open(
            array(PHP_BINARY, '-d', 'display_errors=stderr', __DIR__ . '/fixtures/shutdown_logout.php', $mode),
            array(1 => $output, 2 => $errors),
            $pipes
        );
        $this->assertIsResource($process);
        $status = proc_close($process);
        rewind($output);
        rewind($errors);

        return array(
            'output' => stream_get_contents($output),
            'errors' => stream_get_contents($errors),
            'status' => $status,
        );
    }
}
