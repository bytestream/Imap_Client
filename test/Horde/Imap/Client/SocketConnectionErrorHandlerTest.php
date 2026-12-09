<?php
/**
 * Tests that stream I/O failures become Horde_Imap_Client_Exception even when
 * an error handler throws on PHP warnings and notices, as Laravel's does.
 *
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_SocketConnectionErrorHandlerTest extends \PHPUnit\Framework\TestCase
{
    private $streams = array();

    private $files = array();

    public function setUp(): void
    {
        parent::setUp();
        require_once __DIR__ . '/Stub/Socket.php';

        set_error_handler(function ($level, $message, $file = '', $line = 0) {
            // Like Laravel: deprecations are logged, everything else throws.
            if (in_array($level, array(E_DEPRECATED, E_USER_DEPRECATED), true)) {
                return true;
            }

            if (error_reporting() & $level) {
                throw new ErrorException($message, 0, $level, $file, $line);
            }

            return false;
        });
    }

    public function tearDown(): void
    {
        restore_error_handler();

        foreach ($this->streams as $stream) {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    public function testImapWriteErrorThrowsWriteError()
    {
        $connection = $this->createConnection(
            Horde_Imap_Client_Socket_Connection_Socket::class,
            'r'
        );

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_WRITEERROR,
            function () use ($connection) {
                $connection->write('1 NOOP', true);
            }
        );
    }

    public function testImapLiteralWriteErrorThrowsWriteError()
    {
        $connection = $this->createConnection(
            Horde_Imap_Client_Socket_Connection_Socket::class,
            'r'
        );
        $literal = fopen('php://memory', 'w+');
        $this->streams[] = $literal;
        fwrite($literal, 'literal data');

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_WRITEERROR,
            function () use ($connection, $literal) {
                $connection->writeLiteral($literal, 12);
            }
        );
    }

    public function testImapReadErrorThrowsReadTimeout()
    {
        $connection = $this->createConnection(
            Horde_Imap_Client_Socket_Connection_Socket::class,
            'w'
        );

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_READTIMEOUT,
            function () use ($connection) {
                $connection->read();
            }
        );
    }

    public function testPop3WriteErrorThrowsWriteError()
    {
        $connection = $this->createConnection(
            Horde_Imap_Client_Socket_Connection_Pop3::class,
            'r'
        );

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_WRITEERROR,
            function () use ($connection) {
                $connection->write('NOOP');
            }
        );
    }

    public function testPop3ReadErrorThrowsReadError()
    {
        $connection = $this->createConnection(
            Horde_Imap_Client_Socket_Connection_Pop3::class,
            'w'
        );

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_READERROR,
            function () use ($connection) {
                $connection->read();
            }
        );
    }

    /**
     * A write error must drop the connection, so that later commands
     * reconnect and logout() doesn't write to the broken stream again.
     */
    public function testWriteErrorDropsConnection()
    {
        $socket = new Horde_Imap_Client_Stub_Socket(array(
            'password' => 'secret',
            'username' => 'user',
        ));
        $socket->setConnection($this->createConnection(
            Horde_Imap_Client_Socket_Connection_Socket::class,
            'r'
        ));

        $this->assertExceptionCode(
            Horde_Imap_Client_Exception::SERVER_WRITEERROR,
            function () use ($socket) {
                $socket->tryLogin('CRAM-MD5');
            }
        );

        $this->assertFalse($socket->hasConnection());
    }

    /**
     * @param string $mode  'r' makes writes fail, 'w' makes reads fail.
     */
    private function createConnection($class, $mode)
    {
        $this->files[] = $path = tempnam(sys_get_temp_dir(), 'horde_imap');
        $stream = fopen($path, $mode);
        $this->streams[] = $stream;

        $connection = (new ReflectionClass($class))->newInstanceWithoutConstructor();
        $debugStream = fopen('php://memory', 'w');
        $this->streams[] = $debugStream;
        $params = array(
            'debug' => new Horde_Imap_Client_Base_Debug($debugStream),
            'timeout' => 1,
        );

        Closure::bind(function () use ($stream, $params) {
            $this->_stream = $stream;
            $this->_params = $params;
            $this->_connected = true;
        }, $connection, $class)();

        return $connection;
    }

    private function assertExceptionCode($code, callable $command)
    {
        try {
            $command();
            $this->fail('Expected a Horde_Imap_Client_Exception.');
        } catch (Horde_Imap_Client_Exception $e) {
            $this->assertSame($code, $e->getCode());
        }
    }
}
