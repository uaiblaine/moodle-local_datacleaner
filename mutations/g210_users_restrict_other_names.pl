# A kept user's alternate names reach the scrambled accounts.
my $from = q~            'other names' => [['firstnamephonetic', 'alternatename', 'middlename', 'lastnamephonetic'], true],~;
my $to = q~            'other names' => [['firstnamephonetic', 'alternatename', 'middlename', 'lastnamephonetic'], false],~;
s/\Q$from\E/$to/s;
