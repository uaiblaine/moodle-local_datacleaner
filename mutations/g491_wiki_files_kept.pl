# The files of a removed user's individual wiki stay.
my $from = q~        self::delete_own_files('wiki_subwikis', 'mod_wiki', 'attachments');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
