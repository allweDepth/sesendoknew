/** Private conversations and groups. */
class MessengerModule {
	init() {
		this.chat = document.querySelector("#inboxView");
		if (!this.chat || window.activeMessenger?.chat === this.chat) return;
		window.activeMessenger?.destroy();
		window.activeMessenger = this;
		this.chatLog = this.chat.querySelector("#privateChatLog");
		this.composer = this.chat.querySelector("#formPrivateMessage");
		this.userId = Number(this.chat.dataset.userId);
		this.expiryLabels = JSON.parse(this.chat.dataset.expiryLabels);
		this.reading = new Set();
		this.peer = 0;
		this.group = 0;
		this.friends = [];
		this.groups = [];
		this.call = new WallchatCall(this);
		this.chatLog.addEventListener("scroll", () => this.readVisibleMessages());
		this.expiryDropdown = $("#privateExpiry").dropdown({
			preserveHTML: false,
			onChange: () => this.syncAttachmentPolicy(),
			onShow() { this.setAttribute("aria-expanded", "true"); },
			onHide() { this.setAttribute("aria-expanded", "false"); },
		});
		this.friendDropdown = $("#privateRecipient").dropdown({
			preserveHTML: false,
			onShow() { this.setAttribute("aria-expanded", "true"); },
			onHide() { this.setAttribute("aria-expanded", "false"); },
		});
		this.deviceModal = $("#privateDeviceModal").modal();
		this.deviceModal.find(".ui.checkbox").checkbox();
		this.bindPrivateChat();
		this.syncCurrentAccess();
		window.E2EMessage.forgetVerification(this.userId);
		this.unlockDevice();
		this.timerTick = setInterval(() => { if (!document.hidden) this.tickChat(); }, 250);
		this.chatTimer = setInterval(() => {
			if (document.hidden) return;
			this.readVisibleMessages();
			this.refreshInbox();
		}, 1500);
	}

	bindPrivateChat() {
		$(document)
			.on("click.wallPrivate", "#btnPrivateDevice", () => this.openDeviceSettings())
			.on("submit.wallPrivate", "#privateDevicePreferences", (event) => this.saveDeviceSettings(event))
			.on("submit.wallPrivate", "#privateDeviceReplacement", (event) => this.saveDeviceSettings(event, "new"))
			.on("submit.wallPrivate", "#privateDeviceRestore", (event) => this.saveDeviceSettings(event, "restore"))
			.on("submit.wallPrivate", "#privateHistoryTransfer", (event) => this.transferHistory(event))
			.on("click.wallPrivate", "#btnComposePrivate", () => {
				this.populateFriendChoices();
				$("#modalPrivateMessage").modal("show");
			})
			.on("click.wallPrivate", "#btnPrivateFriends", () => {
				this.renderFriends();
				$("#privateFriendsModal").modal("show");
			})
			.on("click.wallPrivate", "#btnPrivateGroup", () => {
				document.querySelector("#privateCreateGroup").reset();
				this.populateGroupChoices();
				this.setDialogFeedback("#privateGroupFeedback", "");
				$("#privateGroupModal").modal("show");
			})
			.on("submit.wallPrivate", "#privateAddFriend", (event) => this.inviteFriend(event))
			.on("submit.wallPrivate", "#privateCreateGroup", (event) => this.createGroup(event))
			.on("click.wallPrivate", "[data-social-action]", (event) => this.updateSocial(event.currentTarget))
			.on("click.wallPrivate", "#privateCallActions [data-call]", (event) => {
				this.call.start(this.peer, this.chat.querySelector("#privateChatTitle").textContent, event.currentTarget.dataset.call);
			})
			.on("submit.wallPrivate", "#formPrivateRecipient", (event) => {
				event.preventDefault();
				const peer = Number(event.currentTarget.elements.peer.value);
				const friend = this.friends.find((entry) => Number(entry.id) === peer && Number(entry.accepted));
				if (!friend) return;
				$("#modalPrivateMessage").modal("hide");
				this.selectPeer(peer, friend.nama || friend.username);
				this.composer.elements.content.focus();
			})
			.on("click.wallPrivate", ".private-conversation", (event) => {
				const button = event.currentTarget;
				this.selectPeer(Number(button.dataset.peer), button.dataset.name, button.dataset.kind === "group");
			})
			.on("click.wallPrivate", "#btnAttachPrivate", () => this.composer.elements.file.click())
			.on("change.wallPrivate", "#privateAttachment", () => this.syncAttachmentPolicy())
			.on("submit.wallPrivate", "#formPrivateMessage", (event) => this.sendPrivate(event))
			.on("click.wallPrivate", ".private-attachment", (event) => this.downloadPrivateAttachment(event))
			.on("click.wallPrivate", ".btnOpenPrivateOnce", (event) => this.openOnce(event.currentTarget))
			.on("click.wallPrivate", ".btnDeletePrivate", (event) => this.removePrivate(event.currentTarget))
			.on("visibilitychange.wallPrivate", () => {
				if (document.hidden) {
					this.clearOnce();
				} else if (this.chat.isConnected) {
					this.tickChat();
					this.refreshInbox();
				}
			});
	}

	async unlockDevice(reportFailure = false) {
		try {
			const state = await window.E2EMessage.init(this.userId);
			if (window.activeMessenger !== this) return false;
			if (!state.enabled) throw new Error("Pesan Pribadi dinonaktifkan. Aktifkan dari perangkat tepercaya.");
			if (!state.verified) throw new Error("Verifikasi perangkat belum selesai. Coba lagi.");
			this.deviceReady = true;
			this.deviceActive = state.active;
			this.syncCurrentAccess();
			this.refreshInbox(true);
			this.call.poll();
			return true;
		} catch (error) {
			if (window.activeMessenger === this) this.lockDevice(error.message);
			if (reportFailure) throw error;
			return false;
		}
	}

	lockDevice(message) {
		this.deviceReady = this.deviceActive = false;
		window.E2EMessage.forgetVerification(this.userId);
		this.call.finish(null, false);
		this.clearOnce();
		this.peer = this.group = 0;
		this.lastMessages = this.lastConversations = null;
		this.friends = [];
		this.groups = [];
		this.composer.reset();
		this.chat.querySelector("#privateChatTitle").textContent = "Percakapan";
		this.chat.querySelector("#privateChatAvatar").replaceChildren(this.icon("comments outline"));
		this.chat.querySelector("#privateConversations").replaceChildren();
		this.chatLog.replaceChildren(this.emptyMessage(message));
		$("#modalPrivateMessage, #privateFriendsModal, #privateGroupModal").modal("hide");
		this.syncCurrentAccess();
	}

	async openDeviceSettings() {
		this.setDialogFeedback("#privateDeviceFeedback", "");
		this.deviceModal.modal("show");
		await this.refreshDeviceSettings();
	}

	async refreshDeviceSettings() {
		const form = this.deviceModal.find("#privateDevicePreferences")[0];
		const replacement = this.deviceModal.find("#privateDeviceReplacement")[0];
		const restore = this.deviceModal.find("#privateDeviceRestore")[0];
		const status = this.deviceModal.find("#privateDeviceStatus")[0];
		const code = this.deviceModal.find("#privateHistoryCode")[0];
		const transfer = this.deviceModal.find("#privateHistoryTransfer")[0];
		form.hidden = replacement.hidden = restore.hidden = code.hidden = transfer.hidden = true;
		status.textContent = "Memeriksa perangkat…";
		try {
			const state = await window.E2EMessage.deviceStatus();
			form.elements.enabled.checked = state.enabled;
			status.textContent = !state.enabled ? "Pesan Pribadi dinonaktifkan."
				: state.trusted ? "Perangkat tepercaya."
				: state.active ? "Perangkat aktif untuk pesan dan panggilan baru." : "Perangkat ini belum aktif.";
			form.hidden = !state.trusted;
			replacement.hidden = !state.enabled || !state.registered || state.verified;
			restore.hidden = !state.enabled || !state.trusted || state.active;
			transfer.hidden = restore.hidden;
			code.hidden = !state.enabled || !state.history_code;
			code.querySelector("code").textContent = state.history_code?.match(/.{1,4}/g).join("-") || "";
			return state;
		} catch (error) {
			status.textContent = error.message;
			return null;
		}
	}

	async saveDeviceSettings(event, action = "toggle") {
		event.preventDefault();
		const form = event.currentTarget;
		const button = form.querySelector("button[type=submit]");
		const enabled = action !== "toggle" || form.elements.enabled.checked;
		button.disabled = true;
		button.classList.add("loading");
		try {
			await window.E2EMessage.configureDevice(this.userId, action, enabled);
			if (window.activeMessenger !== this) return;
			this.lockDevice(enabled ? "Memverifikasi perangkat…" : "Pesan Pribadi dinonaktifkan.");
			if (enabled) await this.unlockDevice(true);
			const state = await this.refreshDeviceSettings();
			if (!state || state.enabled !== enabled || (enabled && !state.verified) || (action !== "toggle" && !state.active)) {
				throw new Error("Status perangkat belum sesuai. Periksa koneksi dan coba lagi.");
			}
			this.setDialogFeedback("#privateDeviceFeedback", "Pengaturan disimpan.");
		} catch (error) {
			this.setDialogFeedback("#privateDeviceFeedback", error.message, true);
		} finally {
			button.disabled = false;
			button.classList.remove("loading");
		}
	}

	async transferHistory(event) {
		event.preventDefault();
		const form = event.currentTarget;
		const button = form.querySelector("button[type=submit]");
		const code = form.elements.code.value.toUpperCase().replace(/[\s-]/g, "");
		if (!/^[A-F0-9]{16}$/.test(code)) {
			this.setDialogFeedback("#privateDeviceFeedback", "Masukkan kode yang tampil di perangkat aktif.", true);
			return;
		}
		button.disabled = true;
		button.classList.add("loading");
		try {
			const result = await window.E2EMessage.transferHistory(this.userId, code, (moved) => {
				if (window.activeMessenger === this) this.setDialogFeedback("#privateDeviceFeedback", `${moved} pesan dipindahkan…`);
			});
			if (window.activeMessenger !== this) return;
			form.reset();
			this.setDialogFeedback("#privateDeviceFeedback", `${result.moved} pesan dipindahkan.${result.skipped ? ` ${result.skipped} pesan dilewati.` : ""}`);
			this.refreshInbox(true);
		} catch (error) {
			if (window.activeMessenger === this) this.setDialogFeedback("#privateDeviceFeedback", error.message, true);
		} finally {
			button.disabled = false;
			button.classList.remove("loading");
		}
	}

	selectPeer(id, name, isGroup = false) {
		if (id === (isGroup ? this.group : this.peer) && id !== 0) return;
		this.clearOnce();
		this.group = isGroup ? id : 0;
		this.peer = isGroup ? 0 : id;
		this.composer.reset();
		this.expiryDropdown.dropdown("set selected", "none");
		this.syncAttachmentPolicy();
		this.composer.elements.receiver_id.value = this.peer || "";
		this.syncCurrentAccess();
		this.chat.querySelector("#privateChatTitle").textContent = name;
		this.chat.querySelector("#privateChatAvatar").textContent = this.initial(name);
		this.chatLog.replaceChildren(this.emptyMessage(id ? "Memuat pesan…" : "Pilih percakapan atau mulai pesan baru."));
		this.lastMessages = null;
		this.showChatError("");
		this.chat.querySelectorAll(".private-conversation").forEach((button) => {
			button.setAttribute("aria-current", String(Number(button.dataset.peer) === id &&
				(button.dataset.kind === "group") === isGroup));
		});
		this.refreshInbox(true);
	}

	refreshInbox(force = false) {
		if (!this.deviceReady || !this.chat.isConnected || document.hidden) return;
		if (this.inboxRequest && !force) return;
		this.inboxRequest?.abort();
		const { peer, group } = this;
		this.inboxRequest = window.Ajax.request({
			url: "/wallchat/private/inbox", method: "GET", data: { peer, group }, silent: true,
			success: ({ data }) => {
				if (peer !== this.peer || group !== this.group || !this.chat.isConnected) return;
				const changed = JSON.stringify(this.friends) !== JSON.stringify(data.friends);
				this.friends = data.friends;
				this.groups = data.groups;
				if (this.deviceActive && !data.device_active) this.call.finish(null, false);
				this.recheckingDevice = false;
				this.deviceActive = data.device_active;
				if (changed) {
					this.renderFriends();
					this.populateFriendChoices();
				}
				this.syncCurrentAccess();
				this.renderConversations(data.conversations);
				if (group && !this.groups.some((item) => Number(item.id) === group && Number(item.joined))) {
					this.selectPeer(0, "Percakapan");
					return;
				}
				if (peer || group) this.renderMessages(data.messages);
				else this.chatLog.replaceChildren(this.emptyMessage("Pilih percakapan atau mulai pesan baru."));
			},
			error: (response, xhr) => {
				if (xhr.status === 423) {
					this.lockDevice(response.message);
					if (!this.recheckingDevice) {
						this.recheckingDevice = true;
						window.E2EMessage.forgetVerification(this.userId);
						this.unlockDevice();
					}
					return;
				}
				if (!this.lastConversations) {
					this.chat.querySelector("#privateConversations").replaceChildren(
						this.element("p", "private-conversation-empty", "Percakapan gagal dimuat. Mencoba lagi…"));
				}
				if (!this.chatLog.querySelector(".private-bubble")) {
					this.chatLog.replaceChildren(this.emptyMessage("Pesan gagal dimuat. Mencoba lagi…"));
				}
			},
			complete: () => { this.inboxRequest = null; },
		});
	}

	renderConversations(conversations) {
		const list = this.chat.querySelector("#privateConversations");
		const signature = JSON.stringify([this.peer, this.group, conversations, this.groups]);
		if (signature === this.lastConversations) return;
		this.lastConversations = signature;
		const focused = list.contains(document.activeElement) ? document.activeElement : null;
		const focusedPeer = focused?.dataset.peer;
		const focusedKind = focused?.dataset.kind;
		list.replaceChildren();
		if (!conversations.length && !this.groups.length) {
			list.append(this.element("p", "private-conversation-empty", "Belum ada percakapan."));
			return;
		}
		const add = (id, name, kind, unread = 0) => {
			const button = this.element("button", "ui fluid left labeled icon button private-conversation");
			button.type = "button";
			button.dataset.peer = id;
			button.dataset.name = name;
			button.dataset.kind = kind;
			button.setAttribute("aria-current", String(Number(id) === (kind === "group" ? this.group : this.peer)));
			button.append(this.icon(kind === "group" ? "users" : "user outline"),
				this.element("strong", "private-conversation-name", name));
			if (Number(unread) > 0) {
				const count = this.element("span", "ui mini blue circular label", unread);
				count.setAttribute("aria-label", `${unread} pesan belum dibaca`);
				button.append(count);
			}
			list.append(button);
			if (focusedPeer === button.dataset.peer && focusedKind === kind) button.focus({ preventScroll: true });
		};
		if (conversations.length) {
			list.append(this.element("h4", "private-list-heading", "Pesan pribadi"));
			for (const conversation of conversations) {
				add(conversation.id, conversation.nama || conversation.username, "direct", conversation.unread);
			}
		}
		const joined = this.groups.filter((group) => Number(group.joined));
		if (joined.length) {
			list.append(this.element("h4", "private-list-heading", "Grup"));
			for (const group of joined) add(group.id, group.name, "group");
		}
		const pending = this.groups.filter((group) => !Number(group.joined));
		if (pending.length) {
			list.append(this.element("h4", "private-list-heading", "Undangan grup"));
			for (const group of pending) {
				const row = this.element("div", "private-social-row private-conversation-empty");
				row.append(this.element("span", "", `${group.name} · ${group.inviter || "Undangan"}`),
					this.socialButton("Terima", "join_group", group.id), this.socialButton("Tolak", "leave_group", group.id));
				list.append(row);
			}
		}
		if (this.group && joined.some((group) => Number(group.id) === this.group)) {
			const row = this.element("div", "private-conversation-empty");
			row.append(this.socialButton("Keluar dari grup ini", "leave_group", this.group));
			list.append(row);
		}
	}

	syncCurrentAccess() {
		const canDirect = Boolean(this.peer && this.friends.some((friend) => Number(friend.id) === this.peer && Number(friend.accepted)));
		const canGroup = Boolean(this.group && this.groups.some((group) => Number(group.id) === this.group && Number(group.joined)));
		this.composer.hidden = !this.deviceActive || (!canDirect && !canGroup);
		for (const button of this.chat.querySelectorAll("#btnComposePrivate, #btnPrivateFriends, #btnPrivateGroup")) {
			button.disabled = !this.deviceReady || (button.id === "btnComposePrivate" && !this.deviceActive);
		}
		for (const button of this.chat.querySelectorAll("#privateCallActions [data-call]")) {
			button.hidden = !this.deviceActive || !canDirect;
			button.disabled = !this.call.listen;
			button.title = this.call.listen ? button.getAttribute("aria-label") : "Panggilan memerlukan HTTPS atau localhost";
		}
		const readOnly = this.chat.querySelector("#privateReadOnly");
		readOnly.hidden = (!this.peer && !this.group) || (this.deviceActive && (canDirect || canGroup));
		readOnly.textContent = this.deviceActive ? "Tambahkan pengguna ini sebagai teman untuk mengirim pesan baru."
			: "Perangkat ini dapat membuka riwayatnya. Aktifkan perangkat di pengaturan untuk mengirim atau menelepon.";
		this.syncAttachmentPolicy();
	}

	populateFriendChoices() {
		const input = document.querySelector("#formPrivateRecipient").elements.peer;
		const menu = document.querySelector("#privateRecipientMenu");
		const selected = input.value;
		const approved = this.friends.filter((friend) => Number(friend.accepted));
		menu.replaceChildren();
		for (const friend of approved) {
			const item = this.element("div", "item", friend.nama || friend.username);
			item.dataset.value = friend.id;
			item.setAttribute("role", "option");
			menu.append(item);
		}
		this.friendDropdown.dropdown("refresh");
		if (selected && approved.some((friend) => String(friend.id) === selected)) {
			this.friendDropdown.dropdown("set selected", selected);
		} else {
			this.friendDropdown.dropdown("clear");
		}
		document.querySelector("#privateRecipientEmpty").hidden = approved.length > 0;
		document.querySelector('[form="formPrivateRecipient"]').disabled = !approved.length;
	}

	populateGroupChoices() {
		const list = document.querySelector("#privateGroupFriends");
		list.replaceChildren();
		for (const friend of this.friends.filter((item) => Number(item.accepted))) {
			const field = this.element("div", "ui checkbox");
			const label = this.element("label", "", friend.nama || friend.username);
			const checkbox = this.element("input", "");
			checkbox.type = "checkbox";
			checkbox.name = "peers[]";
			checkbox.value = friend.id;
			checkbox.id = "privateGroupMember" + friend.id;
			label.htmlFor = checkbox.id;
			field.append(checkbox, label);
			list.append(field);
			$(field).checkbox();
		}
		if (!list.childElementCount) list.append(this.element("p", "", "Tambahkan teman untuk mengundang anggota."));
	}

	renderFriends() {
		const approved = document.querySelector("#privateFriendList");
		const requests = document.querySelector("#privateFriendRequests");
		approved.replaceChildren();
		requests.replaceChildren();
		let pending = 0;
		for (const friend of this.friends) {
			const accepted = Number(friend.accepted);
			const row = this.element("div", "private-social-row");
			row.append(this.element("span", "", `${friend.nama || friend.username} · @${friend.username}`));
			if (!accepted) {
				pending++;
				row.append(this.socialButton("Terima", "accept_friend", friend.id));
			}
			row.append(this.socialButton(accepted ? "Hapus teman" : "Tolak", "remove_friend", friend.id));
			(accepted ? approved : requests).append(row);
		}
		if (!approved.childElementCount) approved.append(this.element("p", "", "Belum ada teman."));
		if (!requests.childElementCount) requests.append(this.element("p", "", "Belum ada undangan."));
		this.chat.querySelector("#privateInviteCount").textContent = pending ? `(${pending})` : "";
	}

	socialButton(text, action, id) {
		const icons = { accept_friend: "check", join_group: "check", remove_friend: "user times", leave_group: "sign out alternate" };
		const button = this.element("button", "ui mini basic labeled icon button");
		button.type = "button";
		button.append(this.icon(icons[action]), document.createTextNode(text));
		button.dataset.socialAction = action;
		button.dataset.id = id;
		return button;
	}

	async inviteFriend(event) {
		event.preventDefault();
		const form = event.currentTarget;
		const button = form.querySelector("button");
		button.disabled = true;
		try {
			await this.privateRequest("/wallchat/private/social", { action: "invite_friend", username: form.elements.username.value });
			form.reset();
			this.setDialogFeedback("#privateFriendFeedback", "Undangan diproses jika username tersedia.");
		} catch (error) {
			this.setDialogFeedback("#privateFriendFeedback", error.message, true);
		} finally {
			button.disabled = false;
		}
	}

	async createGroup(event) {
		event.preventDefault();
		const data = new FormData(event.currentTarget);
		data.set("action", "create_group");
		const name = String(data.get("name")).trim();
		const button = document.querySelector('[form="privateCreateGroup"]');
		button.disabled = true;
		try {
			const { id } = await this.privateRequest("/wallchat/private/social", data);
			this.groups = [{ id, name, joined: 1 }, ...this.groups];
			$("#privateGroupModal").modal("hide");
			this.selectPeer(Number(id), name, true);
		} catch (error) {
			this.setDialogFeedback("#privateGroupFeedback", error.message, true);
		} finally {
			button.disabled = false;
		}
	}

	async updateSocial(button) {
		if (button.disabled) return;
		const action = button.dataset.socialAction;
		const id = Number(button.dataset.id);
		if (button.textContent === "Hapus teman" && !await DialogEngine.ask("Hapus teman ini?", { title: "Hapus teman", approveText: "Hapus teman" })) return;
		if (action === "leave_group" && this.group === id && !await DialogEngine.ask("Keluar dari grup ini?", { title: "Keluar dari grup", approveText: "Keluar" })) return;
		if (!this.chat.isConnected) return;
		button.disabled = true;
		try {
			await this.privateRequest("/wallchat/private/social", { action, id });
			if (action === "leave_group" && this.group === id) this.selectPeer(0, "Percakapan");
			this.refreshInbox(true);
		} catch (error) {
			if (button.closest("#privateFriendsModal")) this.setDialogFeedback("#privateFriendFeedback", error.message, true);
			else this.showChatError(error.message);
		} finally {
			button.disabled = false;
		}
	}

	setDialogFeedback(selector, message, error = false) {
		const feedback = document.querySelector(selector);
		feedback.textContent = message;
		feedback.hidden = !message;
		feedback.classList.toggle("negative", error);
	}

	renderMessages(messages) {
		const now = performance.now();
		const nearBottom = this.lastMessages === null ||
			this.chatLog.scrollHeight - this.chatLog.clientHeight - this.chatLog.scrollTop < 48;
		const oldBubbles = new Map(Array.from(this.chatLog.querySelectorAll(".private-bubble"),
			(bubble) => [Number(bubble.dataset.id), bubble]));
		const bubbles = messages.map((message) => {
			let bubble = oldBubbles.get(message.id);
			oldBubbles.delete(message.id);
			if (!bubble) bubble = this.createBubble(message);
			if (message.read) {
				delete bubble.dataset.unread;
				const attachment = bubble.querySelector(".private-attachment");
				if (attachment) attachment.hidden = false;
			}
			if (message.outgoing) {
				bubble.querySelector(".private-read-status").textContent = message.read && !message.group ? "Dibaca" : "Terkirim";
			}
			if (message.remaining_ms !== null) {
				const deadline = now + message.remaining_ms;
				bubble.dataset.deadline = Math.min(Number(bubble.dataset.deadline || Infinity), deadline);
			}
			return bubble;
		});
		const signature = messages.map((message) => message.id).join(",");
		if (this.lastMessages !== signature || oldBubbles.size) {
			this.lastMessages = signature;
			this.chatLog.querySelector(".private-empty")?.remove();
			for (const bubble of oldBubbles.values()) bubble.remove();
			for (const bubble of bubbles) if (!bubble.isConnected) this.chatLog.append(bubble);
			if (!bubbles.length) this.chatLog.append(this.emptyMessage("Belum ada pesan dalam percakapan ini."));
			if (nearBottom) this.chatLog.scrollTop = this.chatLog.scrollHeight;
		}
		this.tickChat();
		this.readVisibleMessages();
	}

	createBubble(message) {
		const bubble = this.element("article", `private-bubble${message.outgoing ? " is-outgoing" : ""}`);
		bubble.dataset.id = message.id;
		const text = this.element("div", "private-bubble-text");
		if (message.sender && !message.outgoing) bubble.append(this.element("strong", "private-sender", message.sender));
		bubble.append(text);
		if (message.locked) {
			const open = this.element("button", "ui small basic primary labeled icon button btnOpenPrivateOnce");
			open.type = "button";
			open.append(this.icon("eye"), document.createTextNode("Buka sekali"));
			open.wrappedKey = message.wrapped_key;
			text.append(open);
		} else {
			text.textContent = message.payload ? "Membuka pesan…" : (message.content ?? "Pesan tidak dapat dibuka.");
			if (message.payload) {
				const atBottom = this.chatLog.scrollHeight - this.chatLog.clientHeight - this.chatLog.scrollTop < 48;
				window.E2EMessage.decryptMessage(message.payload, this.userId).then((opened) => {
					if (!bubble.isConnected) return;
					text.textContent = opened.text;
					const attachment = bubble.querySelector(".private-attachment");
					if (attachment && opened.attachment) {
						attachment.encryptedAttachment = opened.attachment;
						attachment.querySelector(".private-attachment-label").textContent = opened.attachment.name;
					}
					if (!message.outgoing && !message.read) bubble.dataset.unread = "1";
					if (atBottom) this.chatLog.scrollTop = this.chatLog.scrollHeight;
					this.readVisibleMessages();
				}).catch(() => { text.textContent = "Pesan terenkripsi tidak dapat dibuka di browser ini."; });
			} else if (!message.outgoing && !message.read && message.content !== null &&
				message.content !== "[Pesan tidak dapat dibuka]") {
				bubble.dataset.unread = "1";
			}
		}
		if (message.attachment) {
			const attachment = this.element("a", "ui mini basic labeled icon button private-attachment");
			attachment.hidden = !message.outgoing && !message.read && message.expiry !== null;
			attachment.append(this.icon("paperclip"), this.element("span", "private-attachment-label",
				message.payload?.encrypted_attachment ? "Lampiran terenkripsi" : message.attachment));
			if (message.payload?.encrypted_attachment) attachment.dataset.encrypted = "1";
			attachment.href = window.appUrl("/wallchat/private/file?id=" + message.id);
			bubble.append(attachment);
		}
		const meta = this.element("div", "private-bubble-meta");
		const time = this.element("time", "", message.created_at.slice(11, 16));
		time.dateTime = message.created_at.replace(" ", "T");
		time.title = message.created_at;
		meta.append(time, this.element("span", "private-read-status"));
		if (message.expiry !== null) {
			bubble.append(this.expiryIndicator(message.expiry));
		}
		if (message.group) {
			bubble.append(meta);
			return bubble;
		}
		const remove = this.element("button", "ui mini basic icon button btnDeletePrivate");
		remove.type = "button";
		remove.title = "Hapus dari kotak Anda";
		remove.setAttribute("aria-label", remove.title);
		remove.append(this.element("i", "trash alternate outline icon"));
		meta.append(remove);
		bubble.append(meta);
		return bubble;
	}

	expiryIndicator(duration) {
		const timer = this.element("div", "private-expiry");
		timer.setAttribute("aria-live", "off");
		timer.dataset.duration = duration;
		const label = this.element("div", "private-expiry-caption");
		label.append(this.icon("clock outline"), this.element("span", "private-expiry-status", this.expiryLabels[duration]));
		const progress = this.element("div", "ui tiny teal progress");
		progress.hidden = true;
		progress.setAttribute("role", "meter");
		progress.setAttribute("aria-label", "Waktu tersisa");
		progress.setAttribute("aria-valuemin", "0");
		progress.setAttribute("aria-valuemax", String(duration));
		progress.append(this.element("div", "bar"));
		timer.append(label, progress);
		return timer;
	}

	tickChat() {
		const now = performance.now();
		for (const bubble of this.chatLog.querySelectorAll("[data-deadline]")) {
			const remaining = Number(bubble.dataset.deadline) - now;
			if (remaining <= 0) {
				bubble.remove();
				this.lastMessages = null;
				continue;
			}
			const timer = bubble.querySelector(".private-expiry");
			const duration = Number(timer.dataset.duration);
			const seconds = Math.ceil(remaining / 1000);
			const countdown = new Date(seconds * 1000).toISOString().slice(seconds >= 3600 ? 11 : 14, 19);
			const label = seconds >= 86400 ? "24:00:00" : countdown;
			timer.querySelector(".private-expiry-status").textContent = label;
			const progress = timer.querySelector(".progress");
			progress.hidden = false;
			progress.setAttribute("aria-valuenow", String(Math.min(seconds, duration)));
			progress.setAttribute("aria-valuetext", label + " tersisa");
			progress.firstElementChild.style.width = `${Math.min(100, remaining / (duration * 10))}%`;
		}
	}

	readVisibleMessages() {
		if (document.hidden || !this.chat.isConnected || this.onceModalOpen) return;
		const log = this.chatLog.getBoundingClientRect();
		for (const bubble of this.chatLog.querySelectorAll("[data-unread]")) {
			const id = Number(bubble.dataset.id);
			if (this.reading.has(id)) continue;
			const rect = bubble.querySelector(".private-bubble-text").getBoundingClientRect();
			const area = Math.min(rect.bottom, log.bottom, window.innerHeight) - Math.max(rect.top, log.top, 0);
			if (area < Math.min(rect.height, 18) || area <= 0) continue;
			this.reading.add(id);
			window.Ajax.request({
				url: "/wallchat/private/read", method: "POST", data: { id }, silent: true,
				success: ({ data }) => {
					delete bubble.dataset.unread;
					if (data.hidden) {
						bubble.remove();
						this.lastMessages = null;
					} else if (data.remaining_ms !== null) {
						bubble.dataset.deadline = performance.now() + data.remaining_ms;
						const attachment = bubble.querySelector(".private-attachment");
						if (attachment) attachment.hidden = false;
						this.tickChat();
					}
				},
				complete: () => this.reading.delete(id),
			});
		}
	}

	async sendPrivate(event) {
		event.preventDefault();
		const form = event.currentTarget;
		if (this.sending || this.composer.hidden) return;
		const data = new FormData(form);
		const { peer, group } = this;
		const content = String(data.get("content") || "").trim();
		if (!content) {
			this.showChatError("Isi pesan diperlukan.");
			return;
		}
		const button = form.querySelector("button[type=submit]");
		this.sending = button.disabled = true;
		this.showChatError("");
		try {
			if (!window.E2EMessage) throw new Error("Enkripsi browser tidak tersedia.");
			const file = data.get("file");
			let payload;
			if (!group && file instanceof File && file.name) {
				const encrypted = await window.E2EMessage.encryptWithAttachment(content, peer, this.userId, file);
				payload = encrypted.payload;
				data.set("file", encrypted.bytes, "lampiran.terenkripsi");
			} else {
				data.delete("file");
				payload = group
					? await window.E2EMessage.encryptGroup(content, group, this.userId)
					: await window.E2EMessage.encrypt(content, peer, this.userId);
			}
			data.set("e2e_payload", payload);
			data.delete("content");
			if (!this.chat.isConnected) return;
			await (group
				? this.privateRequest("/wallchat/private/group/message", { group, e2e_payload: payload })
				: this.privateRequest("/wallchat/private", data));
			if (peer === this.peer && group === this.group) {
				form.elements.content.value = "";
				form.elements.file.value = "";
				this.syncAttachmentPolicy();
				this.chatLog.scrollTop = this.chatLog.scrollHeight;
				this.refreshInbox(true);
			}
		} catch (error) {
			if (peer === this.peer && group === this.group) this.showChatError(error.message);
		} finally {
			this.sending = button.disabled = false;
		}
	}

	async downloadPrivateAttachment(event) {
		const link = event.currentTarget;
		if (!link.dataset.encrypted) return;
		event.preventDefault();
		const metadata = link.encryptedAttachment;
		if (!metadata || !this.deviceReady || link.classList.contains("loading")) return;
		link.classList.add("loading");
		try {
			const response = await fetch(link.href, { cache: "no-store" });
			if (!response.ok) throw new Error("Lampiran telah kedaluwarsa atau tidak dapat diakses.");
			const bytes = await window.E2EMessage.decryptAttachment(await response.arrayBuffer(), metadata);
			if (!link.isConnected || !this.deviceReady) return;
			const url = URL.createObjectURL(new Blob([bytes], { type: "application/octet-stream" }));
			const download = document.createElement("a");
			download.href = url;
			download.download = metadata.name;
			download.click();
			setTimeout(() => URL.revokeObjectURL(url), 1000);
		} catch (error) {
			this.showChatError(error.message || "Lampiran tidak dapat dibuka.");
		} finally {
			link.classList.remove("loading");
		}
	}

	async openOnce(button) {
		if (button.disabled || this.onceModalOpen) return;
		button.disabled = true;
		const bubble = button.closest(".private-bubble");
		const peer = this.peer;
		try {
			if (button.wrappedKey) await window.E2EMessage.canOpen(button.wrappedKey, this.userId);
			if (!bubble.isConnected || document.hidden || peer !== this.peer) return;
			const { opened } = await this.privateRequest("/wallchat/private/read", { id: bubble.dataset.id, open_once: 1 });
			const plain = opened.payload
				? await window.E2EMessage.decryptMessage(opened.payload, this.userId)
				: { text: opened.content, attachment: null };
			let attachmentBytes;
			if (opened.download) {
				const bytes = Uint8Array.from(atob(opened.download.bytes), (character) => character.charCodeAt(0));
				attachmentBytes = plain.attachment ? await window.E2EMessage.decryptAttachment(bytes, plain.attachment) : bytes;
			}
			bubble.remove();
			this.lastMessages = null;
			if (!this.chat.isConnected || document.hidden || peer !== this.peer) return;
			const modal = $("#privateOnceModal");
			modal.find("#privateOnceContent").text(plain.text);
			if (opened.download) {
				this.onceAttachmentUrl = URL.createObjectURL(new Blob([attachmentBytes], { type: opened.download.mime }));
				const name = plain.attachment?.name || opened.download.name;
				modal.find("#privateOnceAttachment")
					.attr({ href: this.onceAttachmentUrl, download: name })
					.prop("hidden", false)
					.find("span").text(name);
			}
			this.onceModalOpen = true;
			modal.modal({
				onHide: () => this.releaseOnceContent(),
				onHidden: () => { this.onceModalOpen = false; this.refreshInbox(true); },
			}).modal("show");
		} catch (error) {
			this.showChatError(error.message);
			this.refreshInbox(true);
		} finally {
			button.disabled = false;
		}
	}

	clearOnce() {
		if (!this.onceModalOpen) return;
		this.releaseOnceContent();
		$("#privateOnceModal").modal("hide");
	}

	releaseOnceContent() {
		$("#privateOnceContent").text("");
		$("#privateOnceAttachment").removeAttr("href download").prop("hidden", true).find("span").text("");
		if (this.onceAttachmentUrl) URL.revokeObjectURL(this.onceAttachmentUrl);
		this.onceAttachmentUrl = null;
	}

	async removePrivate(button) {
		if (button.disabled) return;
		const bubble = button.closest(".private-bubble");
		const approved = await DialogEngine.ask("Pesan akan dihapus dari kotak Anda.", {
			title: "Hapus pesan", approveText: "Hapus pesan", icon: "trash alternate outline",
		});
		if (!approved || !bubble?.isConnected) return;
		button.disabled = true;
		try {
			await this.privateRequest("/wallchat/private/delete", { id: bubble.dataset.id });
			bubble.remove();
			this.lastMessages = null;
			this.refreshInbox(true);
		} catch (error) {
			this.showChatError(error.message);
		} finally {
			button.disabled = false;
		}
	}

	privateRequest(url, data) {
		const isForm = data instanceof FormData;
		return new Promise((resolve, reject) => window.Ajax.request({
			url, data, method: "POST", silent: true,
			processData: !isForm, ...(isForm ? { contentType: false } : {}),
			success: (response) => resolve(response.data),
			error: (response) => reject(new Error(response.message || "Operasi pesan gagal.")),
		}));
	}

	syncAttachmentPolicy() {
		const temporary = this.composer.elements.expire_after_read.value !== "none";
		this.composer.elements.file.disabled = Boolean(this.group);
		if (this.group) this.composer.elements.file.value = "";
		this.chat.querySelector("#privateAttachmentName").value = this.composer.elements.file.files[0]?.name || "";
		this.chat.querySelector("#privateExpiryField").hidden = Boolean(this.group);
		this.chat.querySelector("#privateAttachmentField").hidden = Boolean(this.group);
		this.chat.querySelector("#privateExpiryHint").hidden = Boolean(!temporary || this.group);
	}

	showChatError(message) {
		const feedback = this.chat.querySelector("#privateChatFeedback");
		feedback.textContent = message;
		feedback.hidden = !message;
	}

	icon(name) {
		const icon = this.element("i", name + " icon");
		icon.setAttribute("aria-hidden", "true");
		return icon;
	}

	element(tag, className, text) {
		const node = document.createElement(tag);
		node.className = className;
		if (text !== undefined) node.textContent = text;
		return node;
	}

	initial(name) {
		return [...name.trim()][0]?.toLocaleUpperCase("id") || "?";
	}

	emptyMessage(text) {
		return this.element("p", "private-empty", text);
	}

	destroy() {
		$(document).off(".wallPrivate");
		clearInterval(this.chatTimer);
		clearInterval(this.timerTick);
		this.inboxRequest?.abort();
		this.clearOnce();
		this.chatLog.replaceChildren();
		this.call?.destroy();
		if (window.activeMessenger === this) window.activeMessenger = null;
		$("#modalPrivateMessage, #privateOnceModal, #privateFriendsModal, #privateGroupModal, #privateDeviceModal").each(function () {
			$(this).modal("hide");
			$(this).modal("destroy").remove();
		});
	}
}
