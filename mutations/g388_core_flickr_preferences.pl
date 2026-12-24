# The users' Flickr tokens stay (LD3).
my $from = q~            'repository_flickr_access_token', 'repository_flickr_access_token_secret',
~;
my $to = q~~;
s/\Q$from\E/$to/s;
