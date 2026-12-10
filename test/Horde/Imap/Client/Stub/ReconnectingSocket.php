<?php
/**
 * IMAP client that logs in on a new printing connection, without a server.
 * The connection answers the client's next command, the LOGOUT.
 *
 * @author     David Dreschner
 * @category   Horde
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

class Horde_Imap_Client_Stub_ReconnectingSocket
extends Horde_Imap_Client_Stub_Socket
{
    protected function _login()
    {
        $this->setConnection(new Horde_Imap_Client_Stub_PrintingConnection(
            array('* BYE Logging out', ($this->_tag + 1) . ' OK Logout completed.'),
            true
        ));
        return true;
    }
}
