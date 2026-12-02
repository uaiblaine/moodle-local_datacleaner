# The cleaned users keep their custom profile field values.
my $from = q~        ['user_info_data', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
