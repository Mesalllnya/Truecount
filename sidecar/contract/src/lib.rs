//! TrueCount Anchor — kontrak storage sederhana di NEAR testnet.
//!
//! Menyimpan Merkle root hasil seal election TrueCount agar hasil
//! riwayat tidak bisa diubah sepihak oleh server (immutable, public).
//!
//! - `set(election_id, merkle_root)` — hanya owner (akun sidecar).
//! - `get(election_id)` — view, gratis, siapa pun bisa memanggil.

use near_sdk::collections::LookupMap;
use near_sdk::{env, near, AccountId, PanicOnDefault};

#[near(contract_state)]
#[derive(PanicOnDefault)]
pub struct TrueCountAnchor {
    /// Akun yang berhak menulis (sidecar TrueCount).
    owner: AccountId,
    /// election_id -> merkle_root (hex sha256, 64 karakter).
    roots: LookupMap<String, String>,
}

#[near]
impl TrueCountAnchor {
    /// Dipanggil satu kali saat deploy.
    #[init]
    pub fn new() -> Self {
        Self {
            owner: env::predecessor_account_id(),
            roots: LookupMap::new(b"r"),
        }
    }

    /// Catat Merkle root sebuah election. Hanya owner yang boleh menulis.
    /// Menimpa root yang sama diizinkan (idempotent untuk retry),
    /// tetapi root berbeda untuk election yang sama DITOLAK —
    /// inilah yang membuat catatan on-chain tidak bisa diubah.
    pub fn set(&mut self, election_id: String, merkle_root: String) {
        assert_eq!(
            env::predecessor_account_id(),
            self.owner,
            "Hanya owner yang boleh menulis anchor"
        );
        Self::assert_valid_root(&merkle_root);

        match self.roots.get(&election_id) {
            Some(existing) => assert_eq!(
                existing, merkle_root,
                "Root election ini sudah tercatat dan tidak boleh diubah"
            ),
            None => {
                self.roots.insert(&election_id, &merkle_root);
                env::log_str(&format!(
                    "ANCHOR election_id={} merkle_root={}",
                    election_id, merkle_root
                ));
            }
        }
    }

    /// Baca root on-chain untuk sebuah election (view, gratis).
    pub fn get(&self, election_id: String) -> Option<String> {
        self.roots.get(&election_id)
    }

    /// Info kontrak untuk debugging UI.
    pub fn owner(&self) -> AccountId {
        self.owner.clone()
    }

    fn assert_valid_root(root: &str) {
        assert_eq!(root.len(), 64, "Merkle root harus 64 karakter hex");
        assert!(
            root.chars().all(|c| c.is_ascii_hexdigit()),
            "Merkle root harus hex"
        );
    }
}
