# The tables of the wiki are named on a site without it.
my $from = q~!self::has_tables('wiki_pages', 'wiki_versions')~;
my $to = q~false~;
s/\Q$from\E/$to/s;
