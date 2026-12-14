<?php

class ChangePasswordMailcowPlugin extends \Tachyon\Plugins\AbstractPlugin
{
    const
        NAME     = 'Change Password Mailcow',
        AUTHOR   = 'Cuttlefish',
        VERSION  = '2.37',
        RELEASE  = '2026-12-11',
        REQUIRED = '2.36.0',
        CATEGORY = 'Security',
        DESCRIPTION = 'Extension to allow users to change their passwords through Mailcow';

    public function Supported() : string
    {
        return 'Use Change Password plugin';
    }
}
