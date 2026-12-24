# The stores are named, and purged, before the file goes (LD11).
s/(            if \(\$deletemucfile\) \{\n                printf\("%s\\n", get_string\('willdeletemuc'.*?\n            \}\n)(            printf\("%s\\n", get_string\('willpurgestores'[^\n]*\n)/$2$1/s;
