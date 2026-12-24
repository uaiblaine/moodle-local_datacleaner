# Every preference of the cleaned users goes, not only the email change.
my $from = q~        ['user_preferences', 'userid', null, ['name' => [
            'newemail', 'newemailkey', 'newemailattemptsleft', 'message_processor_email_email',
            'badges_email_verify_address', 'badges_email_verify_secret', 'badges_email_verify_password',
        ]]],~;
my $to = q~        ['user_preferences', 'userid', null],~;
s/\Q$from\E/$to/s;
