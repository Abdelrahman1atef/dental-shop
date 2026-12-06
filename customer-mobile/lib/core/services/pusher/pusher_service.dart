import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';
import '../../utils/log.dart';
import 'pusher_config.dart';
import '../../locator/service_locator.dart';
import '../../network/impl/dio_consumer.dart';
import 'pusher_event_registry.dart';

class PusherService {
  static const String subscriptionSucceededEvent =
      'pusher:subscription_succeeded';
  static final PusherService _instance = PusherService._internal();
  factory PusherService() => _instance;
  PusherService._internal();

  PusherChannelsFlutter? _pusher;
  final PusherEventRegistry _eventRegistry = PusherEventRegistry();

  bool _isInitialized = false;

  Future<void> initialize(String channelName) async {
    if (!PusherConfig.isConfigured) {
      Log.debug('Pusher app key not set — PusherService disabled.');
      return;
    }

    if (_isInitialized) {
      await subscribeToChannel(channelName);
      return;
    }

    try {
      _pusher = PusherChannelsFlutter.getInstance();
      Log.debug("Initializing Pusher for channel: $channelName");

      await _pusher!.init(
        apiKey: PusherConfig.appKey,
        cluster: PusherConfig.cluster,
        onConnectionStateChange: _onConnectionStateChange,
        onError: _onError,
        onSubscriptionSucceeded: _onSubscriptionSucceeded,
        onEvent: _onGlobalEvent,
        onSubscriptionError: _onSubscriptionError,
        onDecryptionFailure: _onDecryptionFailure,
        onMemberAdded: _onMemberAdded,
        onMemberRemoved: _onMemberRemoved,
        onAuthorizer: _onAuthorizer,
      );

      await _pusher!.connect();
      await _pusher?.subscribe(channelName: channelName);

      _isInitialized = true;
      Log.debug('Pusher initialized successfully');
    } catch (e) {
      Log.debug('Pusher Initialization Error: $e');
    }
  }

  void _onGlobalEvent(PusherEvent event) {
    _eventRegistry.handle(event);
  }

  void registerEventHandler(
    String channelName,
    String eventName,
    void Function(dynamic) callback,
  ) {
    _eventRegistry.register(channelName, eventName, callback);
  }

  void unregisterEventHandler(String channelName, String eventName) {
    _eventRegistry.unregister(channelName, eventName);
  }

  // ------------------------
  // Pusher Callbacks
  // ------------------------
  void _onConnectionStateChange(String currentState, String previousState) {
    Log.debug('Pusher Connection State: $previousState -> $currentState');
  }

  void _onError(String message, int? code, dynamic e) {
    Log.debug('Pusher Error: $message (code: $code)');
  }

  void _onSubscriptionSucceeded(String channelName, dynamic data) {
    _eventRegistry.handleSubscriptionSucceeded(
      channelName,
      data,
      subscriptionSucceededEvent,
    );
  }

  void _onSubscriptionError(String message, dynamic e) {
    Log.debug('Subscription Error: $message');
  }

  void _onDecryptionFailure(String event, String reason) {
    Log.debug('Decryption Failure: $event, reason: $reason');
  }

  void _onMemberAdded(String channelName, PusherMember member) {
    Log.debug('Member added to $channelName: ${member.userId}');
  }

  void _onMemberRemoved(String channelName, PusherMember member) {
    Log.debug('Member removed from $channelName: ${member.userId}');
  }

  // ------------------------
  // Subscribe/Unsubscribe
  // ------------------------
  Future<void> subscribeToChannel(String channelName) async {
    Log.debug(
      "🔌 subscribeToChannel called for: $channelName. _pusher: $_pusher, _isInitialized: $_isInitialized",
    );
    if (_pusher == null || !_isInitialized) {
      Log.debug('❌ Pusher not initialized, cannot subscribe.');
      return;
    }

    try {
      Log.debug("⏳ Subscribing to $channelName...");
      await _pusher!.subscribe(channelName: channelName);
      Log.debug('✅ Subscribed to channel: $channelName');
    } catch (e) {
      Log.debug('❌ Error subscribing to channel $channelName: $e');
    }
  }

  Future<void> unsubscribeFromChannel(String channelName) async {
    try {
      await _pusher?.unsubscribe(channelName: channelName);
      _eventRegistry.removeChannel(channelName);
      Log.debug('Unsubscribed from channel: $channelName');
    } catch (e) {
      Log.debug('Error unsubscribing from channel $channelName: $e');
    }
  }

  void disconnect() {
    _pusher?.disconnect();
    _isInitialized = false;
  }

  String? _socketId;
  String? get socketId => _socketId;

  Future<Map<String, dynamic>?> _onAuthorizer(
    String channel,
    String socketId,
    options,
  ) async {
    try {
      _socketId = socketId;
      final dioConsumer = sl<DioConsumer>();
      final result = await dioConsumer.post<Map<String, dynamic>>(
        path: PusherConfig.authEndpointFor(channel),
        body: {'socket_id': socketId, 'channel_name': channel},
        parser: (json) => json,
      );

      return await result.fold(
        onSuccess: (data) {
          return data;
        },
        onFailure: (failure) {
          Log.error(failure.message);
          return null;
        },
      );
    } catch (e) {
      Log.error(e.toString());
      return null;
    }
  }
}
