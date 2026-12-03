# No cache purge after the OAuth 2 server rows go: the key files survive.
my $from = q~            return;
        }
        purge_all_caches();
~;
my $to = q~            return;
        }
~;
s/\Q$from\E/$to/s;
