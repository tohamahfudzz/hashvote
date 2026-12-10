
from pathlib import Path

# Lokasi folder utama proyek
BASE_DIR = Path.home() / "Documents" / "HashVote"

# Struktur folder dan file proyek
structure = {
    "frontend": {
        "files": ["index.html", "login.html", "register.html"],
        "admin": {
            "files": [],
            "pemilihan": {
                "files": ["index.html", "tambah.html", "detail.html"]
            },
            "kandidat": {
                "files": ["index.html", "tambah.html"]
            },
            "pemilih": {
                "files": ["index.html"]
            },
            "hasil": {
                "files": ["index.html"]
            },
            "audit": {
                "files": ["index.html"]
            }
        },
        "pemilih": {
            "files": [
                "dashboard.html",
                "pemilihan.html",
                "detail-pemilihan.html",
                "pilih-kandidat.html",
                "status-voting.html",
                "hasil.html"
            ]
        },
        "assets": {
            "files": [],
            "css": {
                "files": [
                    "style.css",
                    "auth.css",
                    "admin-dashboard.css",
                    "pemilihan.css",
                    "kandidat.css",
                    "pemilih.css",
                    "voting.css",
                    "hasil.css",
                    "audit.css"
                ]
            },
            "js": {
                "files": ["api.js", "auth.js"],
                "admin": {
                    "files": [
                        "dashboard.js",
                        "pemilihan.js",
                        "kandidat.js",
                        "pemilih.js",
                        "hasil.js",
                        "audit.js"
                    ]
                },
                "pemilih": {
                    "files": [
                        "dashboard.js",
                        "pemilihan.js",
                        "voting.js",
                        "status-voting.js",
                        "hasil.js"
                    ]
                }
            },
            "img": {
                "files": []
            }
        }
    },

    "backend": {
        "files": [],
        "config": {
            "files": ["database.php", "app.php"]
        },
        "includes": {
            "files": [
                "auth.php",
                "response.php",
                "validation.php",
                "helpers.php"
            ]
        },
        "security": {
            "files": [
                "password.php",
                "hash.php",
                "hash_chain.php"
            ]
        },
        "api": {
            "files": [],
            "auth": {
                "files": ["login.php", "register.php", "logout.php"]
            },
            "admin": {
                "files": [],
                "pemilihan": {
                    "files": [
                        "list.php",
                        "create.php",
                        "detail.php",
                        "update.php",
                        "delete.php"
                    ]
                },
                "kandidat": {
                    "files": [
                        "list.php",
                        "create.php",
                        "update.php",
                        "delete.php"
                    ]
                },
                "pemilih": {
                    "files": ["list.php", "assign.php"]
                },
                "hasil": {
                    "files": ["list.php"]
                },
                "audit": {
                    "files": ["verify.php", "history.php"]
                }
            },
            "pemilih": {
                "files": [],
                "pemilihan": {
                    "files": ["list.php"]
                },
                "voting": {
                    "files": ["submit.php", "status.php"]
                },
                "hasil": {
                    "files": ["list.php"]
                }
            }
        },
        "uploads": {
            "files": [".htaccess"],
            "kandidat": {
                "files": []
            }
        }
    },

    "database": {
        "files": ["schema.sql", "seed.sql"]
    },

    "docs": {
        "files": [
            "architecture.md",
            "database-design.md",
            "api-documentation.md",
            "security.md"
        ]
    }
}

# File root
root_files = [
    "README.md",
    ".gitignore"
]


def create_structure(base, data):
    """Membuat folder dan file secara rekursif."""

    for name, content in data.items():
        folder_path = base / name
        folder_path.mkdir(parents=True, exist_ok=True)

        for filename in content.get("files", []):
            file_path = folder_path / filename

            if not file_path.exists():
                file_path.touch()
                print(f"[FILE] {file_path}")

        # Membuat subfolder
        subfolders = {
            key: value
            for key, value in content.items()
            if key != "files"
        }

        create_structure(folder_path, subfolders)


def main():
    print("=" * 50)
    print("       HASHVOTE PROJECT STRUCTURE GENERATOR")
    print("=" * 50)

    BASE_DIR.mkdir(parents=True, exist_ok=True)

    # Membuat seluruh struktur folder
    create_structure(BASE_DIR, structure)

    # Membuat file root
    for filename in root_files:
        file_path = BASE_DIR / filename

        if not file_path.exists():
            file_path.touch()
            print(f"[FILE] {file_path}")

    print("\n" + "=" * 50)
    print("STRUKTUR HASHVOTE BERHASIL DIBUAT!")
    print(f"Lokasi: {BASE_DIR}")
    print("=" * 50)


if __name__ == "__main__":
    main()
