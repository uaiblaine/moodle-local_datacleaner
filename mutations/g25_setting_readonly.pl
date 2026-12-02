# The setting stays editable when pinned.
my $from = q~        return lib::is_original_wwwroot_pinned();
    }~;
my $to = q~        return false;
    }~;
s/\Q$from\E/$to/s;
