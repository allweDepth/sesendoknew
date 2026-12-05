/* One-to-one media uses WebRTC. Only encrypted session descriptions pass through the app. */
class WallchatCall {
	constructor(chat) {
		this.chat = chat;
		this.panel = document.querySelector("#privateCallPanel");
		this.localVideo = this.panel.querySelector("#privateLocalVideo");
		this.remoteVideo = this.panel.querySelector("#privateRemoteVideo");
		this.remoteAudio = this.panel.querySelector("#privateRemoteAudio");
		this.listen = typeof RTCPeerConnection === "function" && Boolean(navigator.mediaDevices?.getUserMedia);
		this.panel.querySelector("#privateCallAccept").addEventListener("click", () => this.accept());
		this.panel.querySelector("#privateCallEnd").addEventListener("click", () => this.finish(null, true));
		this.panel.querySelector("#privateCallMute").addEventListener("click", () => this.toggle("audio"));
		this.panel.querySelector("#privateCallCamera").addEventListener("click", () => this.toggle("video"));
		this.panel.querySelector("#privateCallPlay").addEventListener("click", () => this.playRemote());
		this.onPageHide = () => this.finish(null, true);
		window.addEventListener("pagehide", this.onPageHide);
		if (this.listen) {
			this.timer = setInterval(() => this.poll(), 1800);
			this.poll();
		}
	}

	request(query) {
		return new Promise((resolve, reject) => window.Ajax.request({
			url: "/wallchat/private/call", method: "GET", data: query, silent: true, timeout: 10000,
			success: (response) => resolve(response.data),
			error: (response) => reject(new Error(response.message || "Panggilan gagal dimuat.")),
		}));
	}

	mutate(action, call, fields = {}) {
		return this.chat.privateRequest("/wallchat/private/call/mutation", { id: call.id, action, ...fields });
	}

	endOnServer(call) {
		fetch("/wallchat/private/call/mutation", {
			method: "POST", keepalive: true,
			headers: { "X-CSRF-TOKEN": window.CSRF_TOKEN, "X-Requested-With": "XMLHttpRequest" },
			body: new URLSearchParams({ id: call.id, action: "end" }),
		}).catch(() => { /* The server lease also expires when a participant leaves. */ });
	}

	async poll() {
		if (!this.chat.deviceActive || this.polling || (!this.current && document.hidden)) return;
		const current = this.current;
		if (current && !current.registered) return;
		this.polling = true;
		try {
			const { call } = await this.request(current ? { id: current.id } : {});
			if (!this.panel.isConnected || this.current !== current) return;
			this.lastPoll = performance.now();
			if (!current && call) {
				this.current = { ...call, peer: Number(call.caller_id), registered: true, incoming: true };
				this.show(this.current, "Panggilan masuk · " + (call.nama || call.username), true);
			} else if (current && !call) {
				this.finish("Panggilan berakhir atau tidak dijawab.", false);
			} else if (current && call && call.answered && current.incoming && !current.pc && !current.accepting) {
				this.finish(null, false);
			} else if (current && call && call.answered && current.pc) {
				if (!current.incoming && !current.pc.remoteDescription) {
					try {
						const answer = await this.decode(current, call.answer, "answer", current.peer);
						if (this.current !== current) return;
						await current.pc.setRemoteDescription(answer);
					} catch (error) {
						if (this.current === current) this.finish("Jawaban panggilan terenkripsi tidak dapat dibuka.", true);
						return;
					}
				}
				if ((!current.incoming || current.accepted) && performance.now() - (current.heartbeat || 0) > 12000) {
					current.heartbeat = performance.now();
					this.mutate("heartbeat", current).catch(() => {});
				}
			}
		} catch (error) {
			if (this.current === current && current && this.lastPoll && performance.now() - this.lastPoll > 24000) {
				this.finish("Koneksi ke layanan panggilan terputus.", true);
			}
		} finally {
			this.polling = false;
		}
	}

	async start(peer, name, kind) {
		if (!peer || this.current) return;
		if (!this.listen || !crypto.randomUUID) {
			this.chat.showChatError("Panggilan memerlukan browser WebRTC melalui HTTPS atau localhost.");
			return;
		}
		const call = { id: crypto.randomUUID(), peer, kind, incoming: false, registered: false };
		this.current = call;
		this.show(call, name);
		try {
			await this.connect(call);
			await call.pc.setLocalDescription(await call.pc.createOffer());
			const envelope = await this.encode(call);
			if (this.current !== call) return;
			await this.mutate("start", call, { peer, kind, envelope });
			call.registered = true;
			if (this.current !== call) {
				this.endOnServer(call);
				return;
			}
			this.lastPoll = performance.now();
			this.status("Menunggu jawaban…");
		} catch (error) {
			if (this.current === call) this.finish(this.callError(error), true);
		}
	}

	async accept() {
		const call = this.current;
		if (!call?.incoming || call.accepting || call.accepted) return;
		call.accepting = true;
		this.panel.querySelector("#privateCallAccept").hidden = true;
		this.panel.querySelector("#privateCallEnd span").textContent = "Akhiri";
		this.status("Menyiapkan panggilan…");
		try {
			const offer = await this.decode(call, call.offer, "offer", call.peer);
			if (this.current !== call) return;
			await this.connect(call);
			await call.pc.setRemoteDescription(offer);
			await call.pc.setLocalDescription(await call.pc.createAnswer());
			const envelope = await this.encode(call);
			if (this.current !== call) return;
			await this.mutate("answer", call, { envelope });
			call.accepted = true;
			if (this.current === call && call.pc.connectionState !== "connected") this.status("Menyambungkan…");
		} catch (error) {
			if (this.current === call) this.finish(this.callError(error), false);
		} finally {
			call.accepting = false;
		}
	}

	async connect(call) {
		const stream = await navigator.mediaDevices.getUserMedia({ audio: true, video: call.kind === "video" });
		if (this.current !== call) {
			stream.getTracks().forEach((track) => track.stop());
			throw new Error("Panggilan dibatalkan.");
		}
		call.stream = stream;
		const { iceServers, sameHostTurn, relayOnly } = await this.request({ ice: 1, peer: call.peer });
		if (this.current !== call) throw new Error("Panggilan dibatalkan.");
		if (sameHostTurn) {
			const host = window.location.hostname;
			iceServers.push({ urls: `stun:${host}:3478` }, {
				urls: [
					`turn:${host}:3478?transport=udp`,
					`turn:${host}:3478?transport=tcp`,
					`turns:${host}:5349?transport=tcp`,
				],
				...sameHostTurn,
			});
		}
		const pc = new RTCPeerConnection({ iceServers, iceTransportPolicy: relayOnly ? "relay" : "all" });
		call.pc = pc;
		this.localVideo.srcObject = stream;
		this.panel.querySelector("#privateCallVideos").hidden = call.kind !== "video";
		this.panel.querySelector("#privateCallMute").hidden = false;
		this.panel.querySelector("#privateCallCamera").hidden = call.kind !== "video";
		for (const track of stream.getTracks()) pc.addTrack(track, stream);

		pc.ontrack = ({ streams }) => {
			if (this.current !== call || !streams[0]) return;
			const media = call.kind === "video" ? this.remoteVideo : this.remoteAudio;
			media.srcObject = streams[0];
			this.playRemote();
		};

		pc.onconnectionstatechange = () => {
			if (this.current !== call) return;
			if (pc.connectionState === "connected") {
				this.status("Terhubung · terenkripsi");
			} else if (pc.connectionState === "failed") {
				this.finish("Panggilan tidak dapat tersambung ke jaringan lawan bicara.", true);
			} else if (pc.connectionState === "disconnected") {
				this.status("Menyambungkan kembali…");
			}
		};
	}

	waitForIce(pc) {
		if (pc.iceGatheringState === "complete") return Promise.resolve();
		return new Promise((resolve) => {
			const done = () => {
				clearTimeout(timeout);
				pc.removeEventListener("icegatheringstatechange", check);
				resolve();
			};
			const check = () => {
				if (pc.iceGatheringState === "complete") done();
			};
			const timeout = setTimeout(done, 7500);
			pc.addEventListener("icegatheringstatechange", check);
			check();
		});
	}

	async encode(call) {
		await this.waitForIce(call.pc);
		if (this.current !== call) throw new Error("Panggilan dibatalkan.");
		const { type, sdp } = call.pc.localDescription;
		return window.E2EMessage.encrypt(JSON.stringify({
			id: call.id, from: this.chat.userId, to: call.peer, kind: call.kind, type, sdp,
		}), call.peer, this.chat.userId);
	}

	async decode(call, envelope, type, from) {
		const value = JSON.parse(await window.E2EMessage.decrypt(JSON.parse(envelope), this.chat.userId));
		if (value.id !== call.id || value.from !== from || value.to !== this.chat.userId ||
			value.kind !== call.kind || value.type !== type || typeof value.sdp !== "string") {
			throw new Error("Identitas sesi panggilan tidak cocok.");
		}
		return { type, sdp: value.sdp };
	}

	show(call, name, incoming = false) {
		this.panel.hidden = false;
		this.panel.querySelector("#privateCallTitle").textContent = name;
		this.panel.querySelector("#privateCallAccept").hidden = !incoming;
		this.panel.querySelector("#privateCallEnd span").textContent = incoming ? "Tolak" : "Akhiri";
		this.status(incoming ? (call.kind === "video" ? "Panggilan video" : "Panggilan suara") : "Menyiapkan panggilan…");
	}

	playRemote() {
		const call = this.current;
		if (!call) return;
		const media = call.kind === "video" ? this.remoteVideo : this.remoteAudio;
		const button = this.panel.querySelector("#privateCallPlay");
		media.play().then(() => {
			if (this.current === call) button.hidden = true;
		}).catch(() => {
			if (this.current === call) button.hidden = false;
		});
	}

	toggle(kind) {
		const track = this.current?.stream?.getTracks().find((candidate) => candidate.kind === kind);
		if (!track) return;
		track.enabled = !track.enabled;
		const button = this.panel.querySelector(kind === "audio" ? "#privateCallMute" : "#privateCallCamera");
		button.querySelector("span").textContent = `${track.enabled ? "Matikan" : "Aktifkan"} ${kind === "audio" ? "mikrofon" : "kamera"}`;
		button.querySelector("i").className = `${kind === "audio" ? "microphone" : "video"}${track.enabled ? " slash" : ""} icon`;
	}

	status(text) {
		this.panel.querySelector("#privateCallStatus").textContent = text;
	}

	callError(error) {
		return ["NotAllowedError", "NotFoundError", "NotReadableError"].includes(error.name)
			? "Mikrofon atau kamera tidak tersedia. Periksa izin browser dan perangkat."
			: error.message;
	}

	finish(message, notify) {
		const call = this.current;
		this.current = null;
		if (call) {
			call.pc?.close();
			call.stream?.getTracks().forEach((track) => track.stop());
			if (notify && call.registered) this.endOnServer(call);
		}
		for (const media of [this.localVideo, this.remoteVideo, this.remoteAudio]) media.srcObject = null;
		for (const id of ["Videos", "Accept", "Mute", "Camera", "Play"]) {
			this.panel.querySelector("#privateCall" + id).hidden = true;
		}
		this.panel.querySelector("#privateCallMute span").textContent = "Matikan mikrofon";
		this.panel.querySelector("#privateCallMute i").className = "microphone slash icon";
		this.panel.querySelector("#privateCallCamera i").className = "video slash icon";
		this.panel.querySelector("#privateCallCamera span").textContent = "Matikan kamera";
		this.panel.querySelector("#privateCallEnd span").textContent = "Tutup";
		this.panel.hidden = !message;
		this.status(message || "");
	}

	destroy() {
		clearInterval(this.timer);
		window.removeEventListener("pagehide", this.onPageHide);
		this.finish(null, true);
	}
}
