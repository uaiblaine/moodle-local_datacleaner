# The cleaned users keep their pending email change.
my $from = q~        ['user_preferences', 'userid', null, ['name' => ['newemail', 'newemailkey', 'newemailattemptsleft']]],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
