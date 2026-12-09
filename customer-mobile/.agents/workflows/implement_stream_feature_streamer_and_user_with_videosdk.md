# Workflow: Implementing Live Streaming (Broadcaster & Viewer) with VideoSDK

> **Conditional provider workflow:** this template does not authorize a VideoSDK or
> other external provider integration. Use it only when a task's current owner decision
> explicitly approves that provider, data flow, credentials and operational boundary.
> Otherwise follow the existing local architecture and do not add provider code.

This workflow serves as a reusable architectural template for building live streaming features in Flutter using **VideoSDK** for WebRTC (audio/video transmission) and a WebSocket service (like **Pusher**) for real-time interactions (e.g., chat, likes, live interactions). 

## 1. Architectural Overview
A robust live streaming feature should be split into two distinct domains to enforce separation of concerns:
- **`broadcaster_feature`**: The Host's UI and business logic (publishing camera/microphone, managing stream health).
- **`viewer_feature`**: The Audience's UI and business logic (consuming the stream, sending interactions).

Both sides rely on an initial REST API call to fetch a **Session Configuration Object** containing the `roomId` and authentication `token` needed to connect to the VideoSDK session.

---

## 2. Broadcaster Implementation (The Host)

The broadcaster is the host of the session. They publish their camera and microphone to the VideoSDK room.

### A. Data Layer
- **Initialization**: The session starts via a REST API call (e.g., `POST /session/start`) which returns the `roomId` and `token`.
- **View Model**: A flattened data model should be created specifically for the UI to handle stream state, viewer counts, and real-time interaction logs without parsing nested JSON structures.

### B. Logic Layer (State Management / Cubit / Bloc)
The State Manager controls the entire lifecycle of the broadcaster's session.
- **Room Creation**: 
  - Call `VideoSDK.createRoom` with `micEnabled: true` and `camEnabled: true`.
  - Use a `CustomAudioTrack` configured with `noiseSuppression`, `echoCancellation`, and `autoGainControl` for optimal voice quality.
  - Set the default camera (typically `defaultCameraIndex: 1` for the front camera).
- **Resilience & Reconnection**: 
  - Wrap `room.join()` in a `try-catch`. If it fails (e.g., network drop), trigger a retry mechanism that waits a few seconds, cleans up any zombie room instances, and attempts to join again.
- **Hardware Controls**:
  - **Camera Switch**: Fetch available `VideoDeviceInfo`, select the next camera, and call `room.changeCam()`. Automatically update a local UI flag (`isMirrored`) to `true` for front cameras and `false` for back cameras so the local preview looks natural to the host.
  - **Mute Controls**: Expose methods to call `muteMic()` and `unmuteMic()`. Explicitly track this intended state to ensure the mic doesn't accidentally unmute during a network reconnect.
- **Background Freeze Mitigation**:
  - When the app is minimized, mobile OSs suspend camera access, which can crash the WebRTC stream.
  - Expose `pauseStream()` (calls `disableCam()` and `muteMic()`) and `resumeStream()` (calls `enableCam()` and `unmuteMic()`). Trigger these via the presentation layer's lifecycle observer.
- **Real-Time Sync**:
  - Subscribe to WebSocket events (e.g., `interaction.received`, `session.ended`).
  - Upon receiving an event, silently fetch the absolute source of truth from the backend REST API without showing a loading spinner, to ensure the host is perfectly synced.

### C. Presentation Layer
- **View Integration**:
  - Use `SystemChrome.setPreferredOrientations` to lock or support specific streaming orientations (portrait/landscape).
  - Implement `WidgetsBindingObserver` to listen to `AppLifecycleState` changes. When `paused`, call the logic layer's `pauseStream()`; when `resumed`, call `resumeStream()`.
- **UI Components (Sections)**:
  - **Video Background**: Wrap the `RTCVideoView` in a highly optimized state builder. Use a `buildWhen` condition to ensure it only rebuilds on major changes (like camera flip or connection loss). Frequent timer ticks or chat messages should **never** rebuild the video renderer.
  - **Overlays**: Layer floating UI elements over the video for controls (mic toggle, camera flip, end stream button) and real-time data (viewer count, chat logs).

---

## 3. Viewer Implementation (The Audience)

The viewer joins the session purely to consume media and interact via text or reactions. They do not publish media.

### A. Data Layer
- **Initialization**: The viewer calls a REST API (e.g., `GET /session/:id`) to fetch the session details, which includes the spectator's `roomId` and `token`.

### B. Logic Layer
- **Spectator Initialization**:
  - Call `VideoSDK.createRoom` with `micEnabled: false` and `camEnabled: false`. Set a `displayName` indicating a viewer.
- **Stream Discovery**:
  - The viewer does not automatically receive video upon joining. The logic layer must listen to `Events.streamEnabled`.
  - When the host's track arrives (`stream.kind == 'video'`), emit a new state signaling the UI to render the video.
- **Interactions & Optimistic UI**:
  - When the viewer submits an action (like sending a chat message), validate it locally, send the REST request, and wait for success.
  - When the WebSocket broadcasts an interaction from another user, parse the payload and *instantly* prepend it to the local UI list for immediate visual feedback, while optionally syncing with the backend in the background.

### C. Presentation Layer
- **View Integration**: 
  - Use an edge-to-edge layout (ignoring Safe Areas) to maximize video immersion.
- **UI Components (Sections)**:
  - **Video Renderer**: Extract the remote `videoStream` from the logic layer. If the stream's renderer exists, wrap it in an `RTCVideoView` (using `RTCVideoViewObjectFitCover`).
  - **Graceful Fallbacks**: If the host drops offline or the video fails, automatically fallback to a static placeholder image (e.g., a thumbnail or "Host disconnected" graphic).
  - **Interaction Overlays**: Floating UI elements for displaying chat, liking, and input fields.

---

## 4. Key Takeaways & Best Practices
1. **Server-Authoritative State**: Never rely on local device clocks to manage session lifecycle (like ending a stream). Local timers are cosmetic. A session ends only when the WebSocket emits an `ended` event or the REST API confirms it.
2. **Optimized Video Rendering**: Isolate `RTCVideoView` widgets in specific components with strict rebuild conditions. Rebuilding the platform video view frequently (e.g., for every incoming chat message) causes severe performance degradation and battery drain.
3. **Optimistic UI Updates**: Process WebSocket payloads to update the UI instantly (e.g., showing a new chat message) while silently syncing with the backend in parallel. This makes the app feel highly responsive.
4. **App Lifecycle Safety**: The Host must explicitly release and restore hardware camera access during background transitions using `WidgetsBindingObserver` to prevent OS-level crashes and frozen streams.
