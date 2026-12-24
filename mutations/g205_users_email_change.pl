# The cleaned users keep their pending email change.
my $from = q~        ['user_preferences', 'userid', null, ['name' => [
            'newemail', 'newemailkey', 'newemailattemptsleft', 'message_processor_email_email',
            'badges_email_verify_address', 'badges_email_verify_secret', 'badges_email_verify_password',
        ]]],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
