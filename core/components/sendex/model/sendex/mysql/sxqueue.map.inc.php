<?php

$xpdo_meta_map['sxQueue'] = array(
  'package'    => 'sendex',
  'version'    => '1.1',
  'table'      => 'sendex_queue',
  'extends'    => 'xPDOSimpleObject',
  'fields'     =>
  array(
    'newsletter_id'   => 0,
    'subscriber_id'   => 0,
    'timestamp'       => 'CURRENT_TIMESTAMP',
    'claimed_at'      => null,
    'claimed_by'      => '',
    'attempts'        => 0,
    'expires_at'      => null,
    'email_to'        => '',
    'email_subject'   => '',
    'email_body'      => '',
    'email_from'      => '',
    'email_from_name' => '',
    'email_reply'     => '',
    'hash'            => '',
  ),
  'fieldMeta'  =>
  array(
    'newsletter_id'   =>
    array(
      'dbtype'     => 'int',
      'precision'  => '10',
      'phptype'    => 'integer',
      'attributes' => 'unsigned',
      'null'       => false,
      'default'    => 0,
    ),
    'subscriber_id'   =>
    array(
      'dbtype'     => 'int',
      'precision'  => '10',
      'phptype'    => 'integer',
      'attributes' => 'unsigned',
      'null'       => false,
      'default'    => 0,
    ),
    'timestamp'       =>
    array(
      'dbtype'  => 'timestamp',
      'phptype' => 'timestamp',
      'null'    => false,
      'default' => 'CURRENT_TIMESTAMP',
    ),
    'claimed_at'      =>
    array(
      'dbtype'  => 'timestamp',
      'phptype' => 'timestamp',
      'null'    => true,
      'default' => null,
    ),
    'claimed_by'      =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '36',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'attempts'        =>
    array(
      'dbtype'     => 'int',
      'precision'  => '10',
      'phptype'    => 'integer',
      'attributes' => 'unsigned',
      'null'       => false,
      'default'    => 0,
    ),
    'expires_at'      =>
    array(
      'dbtype'  => 'timestamp',
      'phptype' => 'timestamp',
      'null'    => true,
      'default' => null,
    ),
    'email_to'        =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '191',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'email_subject'   =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '191',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'email_body'      =>
    array(
      'dbtype'  => 'text',
      'phptype' => 'string',
      'null'    => true,
      'default' => '',
    ),
    'email_from'      =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '191',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'email_from_name' =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '191',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'email_reply'     =>
    array(
      'dbtype'    => 'varchar',
      'precision' => '191',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
    'hash'            =>
    array(
      'dbtype'    => 'char',
      'precision' => '40',
      'phptype'   => 'string',
      'null'      => true,
      'default'   => '',
    ),
  ),
  'indexes'    =>
  array(
    'newsletter_id' =>
    array(
      'alias'   => 'newsletter_id',
      'primary' => false,
      'unique'  => false,
      'type'    => 'BTREE',
      'columns' =>
      array(
        'newsletter_id' =>
        array(
          'length'    => '',
          'collation' => 'A',
          'null'      => false,
        ),
      ),
    ),
    'subscriber_id' =>
    array(
      'alias'   => 'subscriber_id',
      'primary' => false,
      'unique'  => false,
      'type'    => 'BTREE',
      'columns' =>
      array(
        'subscriber_id' =>
        array(
          'length'    => '',
          'collation' => 'A',
          'null'      => false,
        ),
      ),
    ),
    'timestamp'     =>
    array(
      'alias'   => 'timestamp',
      'primary' => false,
      'unique'  => false,
      'type'    => 'BTREE',
      'columns' =>
      array(
        'timestamp' =>
        array(
          'length'    => '',
          'collation' => 'A',
          'null'      => false,
        ),
      ),
    ),
    'hash'          =>
    array(
      'alias'   => 'hash',
      'primary' => false,
      'unique'  => true,
      'type'    => 'BTREE',
      'columns' =>
      array(
        'hash' =>
        array(
          'length'    => '',
          'collation' => 'A',
          'null'      => false,
        ),
      ),
    ),
  ),
  'aggregates' =>
  array(
    'Newsletter' =>
    array(
      'class'       => 'sxNewsletter',
      'local'       => 'newsletter_id',
      'foreign'     => 'id',
      'cardinality' => 'one',
      'owner'       => 'foreign',
    ),
    'Subscriber' =>
    array(
      'class'       => 'sxSubscriber',
      'local'       => 'subscriber_id',
      'foreign'     => 'id',
      'cardinality' => 'one',
      'owner'       => 'foreign',
    ),
  ),
);
