# The password of a pending backpack connection stays (LD3).
my $from = q~            'badges_email_verify_backpackid', 'badges_email_verify_password',
~;
my $to = q~            'badges_email_verify_backpackid',
~;
s/\Q$from\E/$to/s;
