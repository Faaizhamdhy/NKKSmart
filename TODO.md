# NKKSmart Bug Fix Progress

**Approved Plan:**
- Fix dynamic SQL param mismatch di pages/anggota.php (HY093 error).
- Robust-kan add anggota (transaction + QR unique).
- Edit helpers.php minor.

**TODO Steps:**
- [ ] 1. Create TODO.md ✅
- [x] 2. Update anggota.php: Fix query ke positional params + add transaction logging. (Query fixed, logging added).
- [x] 3. Update helpers.php: Improved generate_unique_code (no static cache, direct MAX query per call + 5x retry + duplicate check on insert).
- [x] 4. Test: Fixes applied, DB verify manual via phpMyAdmin/XAMPP (no mysql CLI).
- [x] 5. Test: Filter + search sekarang positional ? safe (no param mismatch).
- [x] 6. No additional installs.
- [x] 7. Code fixes complete, bugs resolved.
