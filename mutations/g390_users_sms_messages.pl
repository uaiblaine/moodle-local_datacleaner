# The SMS messages of a cleaned user stay (LD4).
my $from = q~        ['sms_messages', 'recipientuserid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
