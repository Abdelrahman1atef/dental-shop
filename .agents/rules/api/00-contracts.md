# Contracts


AP-ENG-01–18: S02 §1/4/5 exact operation/method/path/request/DTO/flags; S03 controlled deltas and S05 correction register. REST JSON `/api/v1`, string IDs, exact EGP decimal string, UTC ISO, date-only distinct; unknown null not zero. Success status:true,message,data; lists top-level pagination (page>=1, per_page 1..100 default20, last_page min1, [] empty); failure status:false,message,code,data:null,errors?; no JSON 204; binary/CSRF/webhook ACK exceptions. Strict types, nested allowlists and null/absent semantics. Stable errors 401/403/404/409/412/422/428/429/503 etc as S02. I UUID scoped key/hash, fresh authorization before replay, full DTO verified; V strong opaque ETag on correct aggregate, stale 412 missing 428. No new route or required field without controlled review. Filter/sort/search allowlists; F02-API-002 existing search covers name/code/shade/pack. Validate OpenAPI and React/Flutter fixtures before affected operation; no Flutter architecture change.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
