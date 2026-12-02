# The popup notification rows stay.
my $from = q~        ['message_popup_notifications', ''],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
