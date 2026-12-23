<?php
/**
 * Copyright 2011-2017 Horde LLC (http://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (LGPL). If you
 * did not receive this file, see http://www.horde.org/licenses/lgpl21.
 *
 * @category   Horde
 * @copyright  2011-2016 Horde LLC
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */

/**
 * Stub for testing the IMAP Socket library.
 * Needed because we need to access protected methods.
 *
 * @author     Michael Slusarz <slusarz@horde.org>
 * @category   Horde
 * @copyright  2011-2016 Horde LLC
 * @ignore
 * @license    http://www.horde.org/licenses/lgpl21 LGPL 2.1
 * @package    Imap_Client
 * @subpackage UnitTests
 */
class Horde_Imap_Client_Stub_Socket extends Horde_Imap_Client_Socket
{
    public $fetch_results;

    private bool $captureSendCmd = false;

    public ?Horde_Imap_Client_Interaction_Pipeline $capturedPipeline = null;

    protected function _sendCmd($cmd)
    {
        if ($this->captureSendCmd) {
            $this->capturedPipeline = ($cmd instanceof Horde_Imap_Client_Interaction_Command)
                ? $this->_pipeline($cmd)
                : $cmd;
            return $this->capturedPipeline;
        }
        return parent::_sendCmd($cmd);
    }

    public function setConnection(Horde_Imap_Client_Socket_Connection_Socket $connection)
    {
        $this->_connection = $connection;
    }

    public function tryLogin($method)
    {
        return $this->_tryLogin($method);
    }

    public function loginWithAvailableMechanisms()
    {
        return $this->_login();
    }

    public function hasConnection()
    {
        return !is_null($this->_connection);
    }

    public function getThreadSort($data)
    {
        return new Horde_Imap_Client_Data_Thread($this->doServerResponse($this->_pipeline(), $data)->data['threadparse'], 'uid');
    }

    public function parseNamespace($data)
    {
        return $this->doServerResponse($this->_pipeline(), $data)->data['namespace'];
    }

    public function parseACL($data)
    {
        return $this->doServerResponse($this->_pipeline(), $data)->data['getacl'];
    }

    public function parseMyACLRights($data)
    {
        return $this->doServerResponse($this->_pipeline(), $data)->data['myrights'];
    }

    public function parseListRights($data)
    {
        return $this->doServerResponse($this->_pipeline(), $data)->data['listaclrights'];
    }

    /**
     * @param array $data  Options:
     *   - results: (Horde_Imap_Client_Fetch_Results)
     */
    public function parseFetch($data, array $opts = array())
    {
        $pipeline = $this->_pipeline();
        if (isset($opts['results'])) {
            $pipeline->fetch = $opts['results'];
        }
        $pipeline->data['modseqs_nouid'] = array();

        return $this->doServerResponse($pipeline, $data);
    }

    public function doServerResponse($pipeline, $data)
    {
        $server = Horde_Imap_Client_Interaction_Server::create(
            new Horde_Imap_Client_Tokenize($data)
        );
        $this->_serverResponse($pipeline, $server);
        return $pipeline;
    }

    public function doResponseCode($data)
    {
        $server = Horde_Imap_Client_Interaction_Server::create(
            new Horde_Imap_Client_Tokenize($data)
        );
        $this->_responseCode($this->_pipeline(), $server);
    }

    public function sendIdWithoutUntaggedResponse()
    {
        $this->_sendID(array());
        $cmd = array_pop($this->_cmdQueue);
        $cmd->pipeline = $this->_pipeline();
        call_user_func($cmd->on_success);
        return $this->_temp['id'];
    }

    public function pipeline($cmd = null)
    {
        return $this->_pipeline($cmd);
    }

    public function fetch($mailbox, $query, array $options = array())
    {
        return $this->fetch_results;
    }

    public function doVanishedPipeline($modseq, Horde_Imap_Client_Ids $ids) {
        $this->captureSendCmd = true;
        $this->_init['capability'] = new Horde_Imap_Client_Data_Capability_Imap();
        return $this->_vanished($modseq, $ids);
    }

    public $searches = array();

    public $searchMatch = null;

    public function search($mailbox, $query = null, array $options = array())
    {
        if ($this->searchMatch === null) {
            return parent::search($mailbox, $query, $options);
        }

        $sent = $query->build($this)['query'];
        $this->searches[] = strval($sent);
        $ids = new Horde_Imap_Client_Ids(str_replace('UID ', '', strval($sent)));

        return array('match' => new Horde_Imap_Client_Ids(array_intersect($ids->ids, $this->searchMatch)));
    }

    public function login()
    {
        if ($this->searchMatch === null) {
            parent::login();
        }
    }

    public function openMailbox($mailbox, $mode = Horde_Imap_Client::OPEN_AUTO)
    {
        if ($this->searchMatch === null) {
            parent::openMailbox($mailbox, $mode);
        }
    }

    public function doVanishedSearch(array $existing, Horde_Imap_Client_Ids $ids)
    {
        $this->searchMatch = $existing;
        $this->_init['capability'] = new Horde_Imap_Client_Data_Capability_Imap();
        return $this->vanished(new Horde_Imap_Client_Mailbox('INBOX'), 1, array('ids' => $ids));
    }

}
