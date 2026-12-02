# The cleaned users keep their auth_oauth2_linked_login rows.
my $from = q~        ['auth_oauth2_linked_login', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
