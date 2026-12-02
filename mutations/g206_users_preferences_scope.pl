# Every preference of the cleaned users goes, not only the email change.
my $from = q~        ['user_preferences', 'userid', null, ['name' => ['newemail', 'newemailkey', 'newemailattemptsleft']]],~;
my $to = q~        ['user_preferences', 'userid', null],~;
s/\Q$from\E/$to/s;
