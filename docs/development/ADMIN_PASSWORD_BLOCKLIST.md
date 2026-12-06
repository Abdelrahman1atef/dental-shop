# Local admin password screening

The synthetic admin identity module uses an offline blocklist derived from
[SecLists xato-net top one million](https://github.com/danielmiessler/SecLists/blob/6169e3d4ed5e894505f024c83a56d10fdc2ee025/Passwords/Common-Credentials/xato-net-10-million-passwords-1000000.txt)
at commit \`6169e3d4ed5e894505f024c83a56d10fdc2ee025\`. Its source SHA-256 is
\`424a3e03a17df0a2bc2b3ca749d81b04e79d59cb7aeec8876a5a3f308d0caf51\`.
The upstream credential collection documents the xato.net source. The
upstream SecLists MIT notice is preserved beside the offline bundle as
\`admin-password-blocklist.LICENSE\`. The bundle stores 10,898 SHA-256 digests.
Neither candidate passwords nor candidate hashes are transmitted.

To update, select a reviewed immutable upstream commit, verify and record the
source checksum and license, and run a local conversion. Decode UTF-8,
skip invalid UTF-8 entries, remove only line endings, retain values of 15–128
Unicode characters, lowercase, hash as UTF-8 and deduplicate/sort the hex
digests. Write LF-separated digests with a final LF and record the bundle
checksum and count. Update the pinned bundle digest in \`AdminIdentity\` in the
same reviewed change. Validate that known blocked and allowed synthetic
passwords behave consistently in bootstrap, activation and change requests.
Missing or corrupt bundles deny password creation or changes. This is a bounded
local screening corpus and does not provide comprehensive breach detection.
