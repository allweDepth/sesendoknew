(function (w) {
	const rsa = { name: "RSA-OAEP", hash: "SHA-256" };
	const encode = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)));
	const decode = (base64) => Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
	const identities = new Map();
	const unlocked = new Map();

	function openDatabase() {
		return new Promise((resolve, reject) => {
			const request = indexedDB.open("sesendok-e2e", 1);
			request.onupgradeneeded = () => request.result.createObjectStore("identity");
			request.onsuccess = () => resolve(request.result);
			request.onerror = () => reject(request.error);
		});
	}

	function loadKey(db, name) {
		return new Promise((resolve, reject) => {
			const request = db.transaction("identity").objectStore("identity").get(name);
			request.onsuccess = () => resolve(request.result);
			request.onerror = () => reject(request.error);
		});
	}

	// Concurrent tabs must agree on the same identity before registering it.
	function saveFirstKey(db, name, key) {
		return new Promise((resolve, reject) => {
			const transaction = db.transaction("identity", "readwrite");
			const store = transaction.objectStore("identity");
			const request = store.get(name);
			let saved;
			request.onsuccess = () => {
				saved = request.result || key;
				if (!request.result) store.add(saved, name);
			};
			transaction.oncomplete = () => resolve(saved);
			transaction.onabort = () => reject(transaction.error);
		});
	}

	async function generateIdentity() {
		const pair = await crypto.subtle.generateKey(
			{ ...rsa, modulusLength: 3072, publicExponent: new Uint8Array([1, 0, 1]) },
			false, ["encrypt", "decrypt"],
		);
		return { pub: await crypto.subtle.exportKey("jwk", pair.publicKey), priv: pair.privateKey };
	}

	function deviceRequest(path, data) {
		return request("/wallchat/" + path, data === undefined ? {} : {
			method: "POST",
			headers: { "X-CSRF-TOKEN": w.CSRF_TOKEN || "" },
			body: new URLSearchParams(data),
		});
	}

	async function request(url, options = {}) {
		const response = await fetch(url, {
			cache: "no-store",
			...options,
			headers: { "X-Requested-With": "XMLHttpRequest", ...options.headers },
		});
		const body = await response.json();
		if (!body.success) throw new Error(body.message || "Operasi enkripsi gagal");
		return body.data;
	}

	async function identity(userId) {
		if (!w.crypto?.subtle || !w.indexedDB) {
			throw new Error("Pesan terenkripsi memerlukan HTTPS atau localhost dan penyimpanan browser.");
		}
		const db = await openDatabase();
		try {
			const name = `rsa-v1:${userId}`;
			const { keys, trusted_key: trustedKey } = await request("/wallchat/key");
			const registered = [keys[userId], trustedKey].filter(Boolean);
			let key = await loadKey(db, name);
			const matches = (candidate) => registered.some((publicKey) =>
				candidate?.pub?.n === publicKey.n && candidate.pub.e === publicKey.e);
			if (registered.length) {
				const active = keys[userId];
				const candidate = active ? await loadKey(db, name + ":" + active.n) : null;
				if (matches(candidate)) key = candidate;
				if (!matches(key) && trustedKey) key = await loadKey(db, name + ":" + trustedKey.n);
				if (!matches(key)) key = await loadKey(db, "rsa-v1");
				if (!matches(key)) {
					throw new Error("Gunakan perangkat ini untuk pesan dan panggilan baru melalui pengaturan perangkat.");
				}
			} else if (!key) {
				key = await saveFirstKey(db, name, await generateIdentity());
			}

			const privateKey = key.priv instanceof CryptoKey
				? key.priv
				: await crypto.subtle.importKey("jwk", key.priv, rsa, false, ["decrypt"]);
			return { publicKey: key.pub, privateKey };
		} finally {
			db.close();
		}
	}

	function localIdentity(userId) {
		if (!identities.has(userId)) {
			identities.set(userId, identity(userId).catch((error) => {
				identities.delete(userId);
				throw error;
			}));
		}
		return identities.get(userId);
	}

	async function unwrap(wrapped, userId) {
		const { privateKey } = await localIdentity(userId);
		return crypto.subtle.decrypt(rsa, privateKey, decode(wrapped));
	}

	w.E2EMessage = {
		init(userId) {
			if (!unlocked.has(userId)) {
				const pending = (async () => {
					const state = await this.deviceStatus();
					if (!state.enabled && !state.registered) return state;
					const { publicKey, privateKey } = await localIdentity(userId);
					const { challenge } = await deviceRequest("key/register", { public_key: JSON.stringify(publicKey) });
					if (challenge) {
						const plain = await crypto.subtle.decrypt(rsa, privateKey, decode(challenge));
						await deviceRequest("device/verify", { nonce: new TextDecoder().decode(plain) });
					}
					return this.deviceStatus();
				})();
				unlocked.set(userId, pending);
				pending.catch(() => {
					if (unlocked.get(userId) === pending) unlocked.delete(userId);
				});
			}
			return unlocked.get(userId);
		},
		deviceStatus() {
			return deviceRequest("device");
		},
		forgetVerification(userId) {
			unlocked.delete(userId);
			identities.delete(userId);
		},
		async configureDevice(userId, action, enabled) {
			const data = { action };
			if (action === "toggle") data.enabled = enabled ? "1" : "0";
			if (action === "new") {
				const { secondary_key: secondary, trusted_key: trusted } = await request("/wallchat/key");
				const db = await openDatabase();
				try {
					// Reuse this site's key only after the user explicitly chose this device.
					const slot = `rsa-v1:${userId}:`;
					const previous = trusted && await loadKey(db, slot + "selected:" + trusted.n);
					const candidate = secondary && await loadKey(db, slot + secondary.n);
					const key = candidate || (previous && await loadKey(db, slot + previous)) || await generateIdentity();
					await saveFirstKey(db, slot + key.pub.n, key);
					if (trusted) {
						await new Promise((resolve, reject) => {
							const tx = db.transaction("identity", "readwrite");
							tx.objectStore("identity").put(key.pub.n, slot + "selected:" + trusted.n);
							tx.oncomplete = resolve;
							tx.onabort = () => reject(tx.error);
						});
					}
					data.public_key = JSON.stringify(key.pub);
				} finally {
					db.close();
				}
			}
			await deviceRequest("device/configure", data);
			this.forgetVerification(userId);
		},
		async transferHistory(userId, code, onProgress) {
			const cursor = { direct_after: 0, group_after: 0 };
			let moved = 0;
			let skipped = 0;
			while (true) {
				const { key, messages } = await deviceRequest("device/history", { action: "list", code, ...cursor });
				if (!messages.length) return { moved, skipped };
				const publicKey = await crypto.subtle.importKey("jwk", key, rsa, false, ["encrypt"]);
				const rows = [];
				for (const message of messages) {
					cursor[message.group ? "group_after" : "direct_after"] = message.id;
					try {
						const wrapped = message.has_envelope
							? encode(await crypto.subtle.encrypt(rsa, publicKey, await unwrap(message.wrapped, userId)))
							: null;
						rows.push({ id: message.id, group: message.group, wrapped });
					} catch (_) {
						skipped++;
					}
				}
				if (rows.length) {
					const result = await deviceRequest("device/history", { action: "save", code, rows: JSON.stringify(rows) });
					moved += result.moved;
					skipped += rows.length - result.moved;
				}
				onProgress(moved);
			}
		},

		async encrypt(text, receiver, userId) {
			await this.init(userId);
			const { keys } = await request("/wallchat/key?receiver_id=" + encodeURIComponent(receiver));
			return this.encryptForKeys(text, keys);
		},
		async encryptWithAttachment(text, receiver, userId, file) {
			if (file.size > 3 * 1024 * 1024) throw new Error("Lampiran pesan maksimal 3 MB.");
			if (!/\.(jpe?g|png|webp|mp4|webm|pdf|docx|xlsx)$/i.test(file.name)) {
				throw new Error("Lampiran harus JPG, PNG, WebP, MP4, WebM, PDF, DOCX, atau XLSX.");
			}
			const key = await crypto.subtle.generateKey({ name: "AES-GCM", length: 256 }, true, ["encrypt"]);
			const iv = crypto.getRandomValues(new Uint8Array(12));
			const bytes = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, key, await file.arrayBuffer());
			const attachment = {
				name: Array.from(file.name).slice(0, 255).join(""),
				key: encode(await crypto.subtle.exportKey("raw", key)), iv: encode(iv),
			};
			const envelope = JSON.parse(await this.encrypt(JSON.stringify({ text, attachment }), receiver, userId));
			envelope.encrypted_attachment = true;
			return { payload: JSON.stringify(envelope), bytes: new Blob([bytes], { type: "application/octet-stream" }) };
		},
		async decryptMessage(payload, userId) {
			const plain = await this.decrypt(payload, userId);
			if (!payload.encrypted_attachment) return { text: plain, attachment: null };
			const message = JSON.parse(plain);
			if (typeof message.text !== "string" || typeof message.attachment?.name !== "string") {
				throw new Error("Data lampiran tidak valid.");
			}
			return message;
		},
		async decryptAttachment(bytes, attachment) {
			const key = await crypto.subtle.importKey("raw", decode(attachment.key), "AES-GCM", false, ["decrypt"]);
			return crypto.subtle.decrypt({ name: "AES-GCM", iv: decode(attachment.iv) }, key, bytes);
		},

		async encryptGroup(text, group, userId) {
			await this.init(userId);
			const { keys } = await request("/wallchat/private/group/keys?group=" + encodeURIComponent(group));
			return this.encryptForKeys(text, keys);
		},
		async encryptForKeys(text, keys) {
			const aes = await crypto.subtle.generateKey({ name: "AES-GCM", length: 256 }, true, ["encrypt"]);
			const iv = crypto.getRandomValues(new Uint8Array(12));
			const ciphertext = await crypto.subtle.encrypt({ name: "AES-GCM", iv }, aes, new TextEncoder().encode(text));
			const raw = await crypto.subtle.exportKey("raw", aes);
			const wrapped = {};
			const epochs = {};
			for (const [id, jwk] of Object.entries(keys)) {
				const publicKey = await crypto.subtle.importKey("jwk", jwk, rsa, false, ["encrypt"]);
				epochs[id] = Number(jwk.device_epoch ?? 0);
				wrapped[id] = encode(await crypto.subtle.encrypt(rsa, publicKey, raw));
			}
			return JSON.stringify({ version: "webcrypto-v1", ciphertext: encode(ciphertext), iv: encode(iv), keys: wrapped, epochs });
		},
		async canOpen(wrapped, userId) {
			await unwrap(wrapped, userId);
		},
		async decrypt(payload, userId) {
			const raw = await unwrap(payload.keys[userId], userId);
			const aes = await crypto.subtle.importKey("raw", raw, "AES-GCM", false, ["decrypt"]);
			const plain = await crypto.subtle.decrypt({ name: "AES-GCM", iv: decode(payload.iv) }, aes, decode(payload.ciphertext));
			return new TextDecoder().decode(plain);
		},
	};
})(window);
